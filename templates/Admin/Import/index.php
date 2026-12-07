<?php
/**
 * @var \App\View\AppView $this
 */
$this->assign('title', 'Import');
$this->assign('heading', 'Import from WordPress');
?>
<div class="row g-4">
    <div class="col-lg-6">
        <form method="post" enctype="multipart/form-data" class="card card-outline card-primary card-body">
            <input type="hidden" name="_csrfToken" value="<?= h($this->getRequest()->getAttribute('csrfToken')) ?>">
            <div class="mb-3">
                <label class="form-label" for="file">Export file</label>
                <input class="form-control" type="file" id="file" name="file" required accept=".xml,.json,application/xml,text/xml,application/json">
                <div class="form-text">In WordPress: Tools → Export → All content → Download Export File.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="media_base">Download images from (optional)</label>
                <input class="form-control" id="media_base" name="media_base" placeholder="http://192.0.2.10:8080">
                <div class="form-text">Only if this server can't reach the old site by its public name.</div>
            </div>
            <button class="btn btn-primary">Import into a changeset</button>
        </form>
    </div>
    <div class="col-lg-6">
        <section class="card"><div class="card-header"><h2 class="card-title h6 mb-0">What happens</h2></div>
        <ul class="card-body mb-0 ps-5">
            <li>Published pages are converted to Markdown, keeping their tree and addresses. Posts are skipped for now.</li>
            <li>Images are downloaded into the media library. Layout (columns, colors) is dropped: the theme decides the look.</li>
            <li>The main menu is rebuilt; links between pages become page links.</li>
            <li>Everything lands in one changeset. Nothing is live until it is published.</li>
            <li>Before publishing: give every image alt text, and resolve each <code>[TO CONFIRM]</code> (embeds, forms, failed images). The checks list them.</li>
        </ul>
        </section>
    </div>
</div>
