<?php
/**
 * An item inside "accordion". accordion.php renders the items; on its own an item is a
 * titled section.
 *
 * @var \App\View\AppView $this
 * @var string|null $label
 * @var string $html
 */
?>
<section><h3 class="h5"><?= h((string)$label) ?></h3><?= $html ?></section>
