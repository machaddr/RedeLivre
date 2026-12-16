<?php

namespace RedeLivre\Controllers;

use RedeLivre\Documents\UploadParts;

use RedeLivre\Core\Application;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;

abstract class Controller
{
    protected Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    protected function view(string $template, array $data = [], int $status = 200): Response
    {
        return Response::view($template, $data, $status);
    }

    protected function redirect(string $path): Response
    {
        return Response::redirect($path);
    }

    /** Return the rotated token so every form on the current page can stay usable. */
    protected function formJson(array $payload, int $status = 200): Response
    {
        return Response::json($payload + [
            'field' => $this->app->config('security.csrf_token_name'),
            'token' => $this->app->csrf()->getOrCreateToken(),
        ], $status)->header('Cache-Control', 'private, no-store');
    }

    protected function editorAttachment(Request $request): ?array
    {
        return UploadParts::take($request, $this->app->session(), (int)$this->app->auth()->id());
    }

    protected function composerError(Request $request, string $redirect, string $message, int $status = 422): Response
    {
        if ($request->wantsJson()) return $this->formJson(['error' => $message], $status);
        $this->app->session()->flash('error', $message);
        return $this->redirect($redirect);
    }

    protected function validateCsrf(Request $request): bool
    {
        $payload = $request->all();
        if (!$this->app->csrf()->validateRequest($payload)) {
            $this->app->session()->flash('error', 'Security token mismatch. Please try again.');
            return false;
        }
        return true;
    }

    /**
     * Handle a single image upload and return a relative public path on success.
     *
     * @param array|null $file    The uploaded file array from $_FILES.
     * @param string     $subDir  Subdirectory under public/uploads where the file should be stored.
     * @param int        $maxSize Maximum allowed size in bytes.
     *
     * @return array{ok:bool,path:?string,message:?string}
     */
    protected function handleImageUpload(?array $file, string $subDir, int $maxSize = \RedeLivre\Documents\MediaTypes::IMAGE_BYTES): array
    {
        if (!$file || !is_array($file)) {
            return ['ok' => true, 'path' => null, 'message' => null];
        }

        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            return ['ok' => true, 'path' => null, 'message' => null];
        }

        if ($error !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'path' => null, 'message' => $this->uploadErrorMessage((int)$error, 'image', $maxSize)];
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxSize) {
            $maxMb = number_format($maxSize / 1048576, 1);
            return ['ok' => false, 'path' => null, 'message' => 'Image must be smaller than ' . $maxMb . ' MB.'];
        }

        $tmpPath = $file['tmp_name'] ?? '';
        if (!is_string($tmpPath) || $tmpPath === '' || !UploadParts::valid($file)) {
            return ['ok' => false, 'path' => null, 'message' => 'Image upload was not completed.'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpPath) ?: '';
        $extensions = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];

        if (!isset($extensions[$mime])) {
            return ['ok' => false, 'path' => null, 'message' => 'Unsupported image type. Use PNG, JPG, GIF, or WebP.'];
        }

        $relativeDir = 'uploads/' . trim($subDir, '/');
        $targetDir = base_path('public/' . $relativeDir);

        if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
            return ['ok' => false, 'path' => null, 'message' => 'Unable to prepare storage for images.'];
        }

        try {
            $filename = bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
        } catch (\Throwable) {
            return ['ok' => false, 'path' => null, 'message' => 'Unable to generate a filename for the image.'];
        }

        $destination = $targetDir . '/' . $filename;
        if (!UploadParts::move($file, $destination)) {
            return ['ok' => false, 'path' => null, 'message' => 'Failed to save the uploaded image.'];
        }

        @chmod($destination, 0640);

        return ['ok' => true, 'path' => $relativeDir . '/' . $filename, 'message' => null];
    }

    /**
     * Handle multiple media uploads (audio/video) and return relative paths.
     *
     * @param array|null $files
     * @param string     $subDir
     * @param int        $maxFiles
     * @param int        $maxSize
     *
     * @return array{ok:bool,items:array<int,array{media_type:string,mime_type:string,path:string,sort_order:int}>,message:?string}
     */
    protected function handleMediaUploads(?array $files, string $subDir, int $maxFiles = 5, int $maxSize = \RedeLivre\Documents\MediaTypes::PLAYABLE_BYTES): array
    {
        if (!$files || !is_array($files)) {
            return ['ok' => true, 'items' => [], 'message' => null];
        }

        $entries = $this->normalizeUploadEntries($files);
        $validEntries = array_values(array_filter(
            $entries,
            static fn ($entry) => (int)($entry['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
        ));

        if (empty($validEntries)) {
            return ['ok' => true, 'items' => [], 'message' => null];
        }

        if (count($validEntries) > $maxFiles) {
            return ['ok' => false, 'items' => [], 'message' => 'You can attach up to ' . $maxFiles . ' media files per post.'];
        }

        $allowed = \RedeLivre\Documents\MediaTypes::PLAYABLE;
        $relativeDir = 'uploads/' . trim($subDir, '/');
        $targetDir = base_path('public/' . $relativeDir);
        if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
            return ['ok' => false, 'items' => [], 'message' => 'Unable to prepare storage for media uploads.'];
        }

        $stored = [];
        foreach ($validEntries as $index => $entry) {
            $error = (int)($entry['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error !== UPLOAD_ERR_OK) {
                $this->cleanupStoredMedia($stored);
                return ['ok' => false, 'items' => [], 'message' => $this->uploadErrorMessage($error, 'media', $maxSize)];
            }

            $size = (int)($entry['size'] ?? 0);
            if ($size <= 0 || $size > $maxSize) {
                $this->cleanupStoredMedia($stored);
                $maxMb = number_format($maxSize / 1048576, 1);
                return ['ok' => false, 'items' => [], 'message' => 'Each media file must be smaller than ' . $maxMb . ' MB.'];
            }

            $tmpPath = $entry['tmp_name'] ?? '';
            if (!is_string($tmpPath) || $tmpPath === '' || !UploadParts::valid($entry)) {
                $this->cleanupStoredMedia($stored);
                return ['ok' => false, 'items' => [], 'message' => 'Media upload was not completed.'];
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($tmpPath) ?: '';
            if (!isset($allowed[$mime])) {
                $this->cleanupStoredMedia($stored);
                return ['ok' => false, 'items' => [], 'message' => __('documents.unsupported')];
            }

            try {
                $filename = bin2hex(random_bytes(12)) . '.' . $allowed[$mime]['extension'];
            } catch (\Throwable) {
                $this->cleanupStoredMedia($stored);
                return ['ok' => false, 'items' => [], 'message' => 'Unable to generate a filename for the media file.'];
            }

            $destination = $targetDir . '/' . $filename;
            if (!UploadParts::move($entry, $destination)) {
                $this->cleanupStoredMedia($stored);
                return ['ok' => false, 'items' => [], 'message' => 'Failed to save one of the media files.'];
            }
            @chmod($destination, 0640);

            $stored[] = [
                'media_type' => $allowed[$mime]['type'],
                'mime_type' => $mime,
                'path' => $relativeDir . '/' . $filename,
                'sort_order' => $index,
            ];
        }

        return ['ok' => true, 'items' => $stored, 'message' => null];
    }

    /**
     * @param array<int,array{path:string}> $items
     */
    private function cleanupStoredMedia(array $items): void
    {
        foreach ($items as $item) {
            if (!empty($item['path'])) {
                $this->removeUpload($item['path']);
            }
        }
    }

    /**
     * @param array{tmp_name:mixed,error:mixed,size:mixed}|array{name:array,tmp_name:array,error:array,size:array} $files
     * @return array<int,array<string,mixed>>
     */
    private function normalizeUploadEntries(array $files): array
    {
        if (!isset($files['name']) || !is_array($files['name'])) {
            return [$files];
        }

        $entries = [];
        $total = count($files['name']);
        for ($i = 0; $i < $total; $i++) {
            $entries[] = [
                'name' => $files['name'][$i] ?? null,
                'type' => $files['type'][$i] ?? null,
                'tmp_name' => $files['tmp_name'][$i] ?? null,
                'error' => $files['error'][$i] ?? null,
                'size' => $files['size'][$i] ?? null,
            ];
        }
        return $entries;
    }

    protected function uploadErrorMessage(int $error, string $context = 'media', ?int $sizeLimit = null): string
    {
        $label = $context === 'image' ? 'image' : 'media file';
        $upperLabel = ucfirst($context === 'image' ? 'Image' : 'Media');
        $limitLabel = null;
        if ($sizeLimit !== null && $sizeLimit > 0) {
            $limitMb = $sizeLimit / 26214400;
            $limitLabel = rtrim(rtrim(number_format($limitMb, 1), '0'), '.') . ' MB';
        }

        switch ($error) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                if ($limitLabel !== null) {
                    return $upperLabel . ' exceeds the upload limit (' . $limitLabel . ').';
                }
                return $upperLabel . ' exceeds the server upload limit (' . (ini_get('upload_max_filesize') ?: 'unknown') . ').';
            case UPLOAD_ERR_PARTIAL:
                return $upperLabel . ' upload was interrupted. Please try again.';
            case UPLOAD_ERR_NO_TMP_DIR:
                return 'Server is missing a temporary directory for uploads. Contact the administrator.';
            case UPLOAD_ERR_CANT_WRITE:
                return 'Failed to write the uploaded ' . $label . '. Check server permissions.';
            case UPLOAD_ERR_EXTENSION:
                return 'A server extension blocked the ' . $label . ' upload.';
            default:
                $suffix = $limitLabel ? ' Maximum size: ' . $limitLabel . '.' : '';
                return $upperLabel . ' upload failed. Please try another file.' . $suffix;
        }
    }

    /**
     * Remove a previously stored upload if it resides within the public/uploads directory.
     */
    protected function removeUpload(?string $relativePath): void
    {
        if (!$relativePath) {
            return;
        }

        $normalized = ltrim($relativePath, '/');
        if (!str_starts_with($normalized, 'uploads/')) {
            return;
        }

        $fullPath = base_path('public/' . $normalized);
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
