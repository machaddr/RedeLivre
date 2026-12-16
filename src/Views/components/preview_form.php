<form method="post" action="/posts/preview" id="preview-request" hidden>
    <?= csrf_field() ?>
    <input type="hidden" name="body">
</form>
