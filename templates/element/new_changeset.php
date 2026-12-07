<?php
/**
 * "New changeset": a title and a button, in the heading of the dashboard and of Changesets.
 *
 * @var \App\View\AppView $this
 */
?>
<form class="d-flex gap-2" method="post" action="/admin/changesets/add">
    <input type="hidden" name="_csrfToken" value="<?= h($this->getRequest()->getAttribute('csrfToken')) ?>">
    <input class="form-control" name="title" placeholder="What is this change about?" required maxlength="255" aria-label="Title of the new changeset">
    <button class="btn btn-primary text-nowrap" type="submit"><i class="bi bi-plus-lg" aria-hidden="true"></i> New changeset</button>
</form>
