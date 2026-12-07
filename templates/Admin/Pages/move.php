<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Site\SiteNode $node
 * @var array<string, string> $parents
 */
$this->assign('title', 'Move: ' . $node->title);
$this->assign('heading', 'Move “' . h($node->title) . '”');
?>
<form method="post" class="card card-outline card-primary card-body" style="max-width: 32rem">
    <input type="hidden" name="_csrfToken" value="<?= h($this->getRequest()->getAttribute('csrfToken')) ?>">
    <div class="mb-3">
        <label class="form-label" for="parent_id">New parent</label>
        <select class="form-select" id="parent_id" name="parent_id">
<?php foreach ($parents as $value => $label) : ?>
            <option value="<?= h((string)$value) ?>"<?= (string)$node->parentId === (string)$value ? ' selected' : '' ?>><?= h($label) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="mb-3">
        <label class="form-label" for="position">Position</label>
        <input class="form-control" type="number" id="position" name="position" value="<?= (int)$node->position ?>">
        <div class="form-text">Pages under the same parent are sorted by this number, smallest first.</div>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit">Save in the changeset</button>
        <a class="btn btn-outline-secondary" href="/admin/pages">Cancel</a>
    </div>
</form>
