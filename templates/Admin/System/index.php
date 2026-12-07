<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, array<string, string>> $sections
 * @var list<array{name: string, version: string, direct: bool, dev: bool}> $packages
 */
$this->assign('title', 'System');
$direct = array_filter($packages, fn(array $p): bool => $p['direct']);
$others = array_filter($packages, fn(array $p): bool => !$p['direct']);
$table = function (array $list): string {
    $rows = '';
    foreach ($list as $p) {
        $rows .= '<tr><td><code>' . h($p['name']) . '</code>' . ($p['dev'] ? ' <span class="badge text-bg-secondary">dev</span>' : '')
            . '</td><td>' . h($p['version']) . '</td></tr>';
    }

    return '<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Package</th><th>Version</th></tr></thead><tbody>'
        . $rows . '</tbody></table></div>';
};
?>
<?php
$this->assign('heading', 'System information');
$this->assign('subtitle', 'What this installation runs. Copy it into a bug report as is: it holds no passwords or tokens.');
?>
<div class="row g-3">
<?php foreach ($sections as $title => $rows) : ?>
    <div class="col-lg-6">
        <section class="card h-100">
            <div class="card-header"><h2 class="card-title h6 mb-0"><?= h($title) ?></h2></div>
            <dl class="card-body row mb-0 small">
<?php foreach ($rows as $label => $value) : ?>
                <dt class="col-sm-5 fw-normal text-body-secondary"><?= h($label) ?></dt>
                <dd class="col-sm-7 text-break"><?= h($value) ?></dd>
<?php endforeach; ?>
            </dl>
        </section>
    </div>
<?php endforeach; ?>
    <div class="col-12">
        <section class="card">
            <div class="card-header"><h2 class="card-title h6 mb-0">Composer packages</h2></div>
            <div class="card-body small">
                <p class="mb-2">Required by Imprimatur (<?= count($direct) ?>):</p>
                <?= $table($direct) ?>
                <details class="mt-3">
                    <summary>Everything else they pull in (<?= count($others) ?>)</summary>
                    <?= $table($others) ?>
                </details>
            </div>
        </section>
    </div>
</div>
