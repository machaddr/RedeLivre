# Attachments

Members can add one file to a post, reply or chat message. The server validates the completed file. The file picker and the API's request limits are additional checks.

| Category | Maximum file size | Formats |
| --- | ---: | --- |
| Images | 2 MB | JPEG, PNG, GIF, WebP |
| Documents | 5 MB | PDF, DOCX, XLSX, PPTX, ODT, ODS, ODP |
| Audio | 25 MB | MP3, AAC, Ogg audio, M4A, WAV, FLAC |
| Video | 25 MB | MP4, WebM, MPEG, AVI, MKV, MOV |

The limits use 1,048,576 bytes per MB. Audio and video playback depends on browser codecs. The Office reader extracts text, tables and embedded pictures. Fonts, page breaks and slide positions can change. Choose **Download** to keep the original layout.

## API clients

Use the account's bearer token in the Authorization header. The `posts` channel covers posts and comments and requires `posts:write`. The `chats` channel requires `chats:write`. Requests still need permission to publish to the destination or take part in the chat.

1. Request `GET /api/v1/uploads/{channel}`. The server returns `direct` and `part` in bytes. Both describe transport limits. Enforce the category limit above even when `direct` is higher.
2. If the file fits `direct`, send it in the multipart field `attachment` alongside the usual fields in the request that creates the post, comment or message.
3. Otherwise send consecutive multipart requests to `POST /api/v1/uploads/{channel}`. Include the original `filename`, total file length in `total`, zero-based byte `offset` and the binary field `part`. Use the advertised part size up to 1,048,576 bytes. Each nonfinal part needs at least 65,536 bytes. If the host cannot accept this size, contact the operator.
4. The response includes a random `receipt` and the next `offset`. Confirm the offset equals the bytes sent so far. Include the same receipt in the field `receipt` on all subsequent parts. Stop if the acknowledgement changes unexpectedly.
5. On completion, include `upload_receipt` with the final multipart request that creates the post, comment or message. Omit `attachment`. Treat the receipt as single use. Check the destination before retrying an uncertain final request to avoid duplicates.

Starting at offset zero replaces an unfinished transfer for the same token and channel. Keep one transfer active per token per channel. Finish within 30 minutes of the first part. If a part fails or the transfer expires, start again with offset zero. Omit bearer tokens and receipts from logs.

## Reading a file

Use the attachment path returned by the API, resolved against the same instance. Send the appropriate read scope for private files. Access to a chat attachment requires current membership. Access to a comment attachment or post document follows the parent post and Space. Keep the instance's `storage` directory outside the web root and include it in [backups](operations.md). Conventional public media and avatars use `public/uploads`.

## Verifying a host

On a test account, send a small image, a document and a recording larger than the PHP upload limit. Check the original downloads and seek within the recording. If requests fail with HTTP 413, compare your reverse proxy limit with PHP's effective `post_max_size` and allow space for multipart overhead. Check that the PHP service account can write to both `storage/cache` and `storage/documents` and that the filesystem has room for active uploads.
