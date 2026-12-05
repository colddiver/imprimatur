<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, mixed> $attributes columns
 * @var list<array<string, mixed>> $children card entries
 */
$columns = (int)($attributes['columns'] ?? 3);
?>
<div class="cards row row-cols-1 row-cols-md-2 row-cols-lg-<?= $columns ?> g-4 my-4">
<?php foreach ($children as $card) : ?>
    <div class="col">
        <?= $this->element('components/card', $card) ?>
    </div>
<?php endforeach; ?>
</div>
