<section class="form-card">
    <h1>Create a space</h1>
    <form method="post" action="/spaces" class="form" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <div class="form-group">
            <label for="name">Space name</label>
            <input type="text" id="name" name="name" required maxlength="150">
        </div>
        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="4" maxlength="800"></textarea>
        </div>
        <div class="form-group">
            <label for="visibility">Visibility</label>
            <select id="visibility" name="visibility">
                <option value="public">Public</option>
                <option value="restricted">Restricted (visible, moderated)</option>
                <option value="private">Private (invite only)</option>
            </select>
        </div>
        <div class="form-group">
            <label for="image">Space image</label>
            <input type="file" id="image" name="image" accept="image/png,image/jpeg,image/gif,image/webp">
            <small class="form-note">Optional. PNG, JPG, GIF, or WebP up to 5&nbsp;MB.</small>
        </div>
        <button type="submit" class="button button-primary">Create space</button>
    </form>
</section>
