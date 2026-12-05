<?php
/**
 * A flash message as a Bootstrap alert, shared by the flash elements (success, error, warning,
 * info, default). Errors and warnings are announced at once (role="alert"); the others politely
 * (role="status"). The close button needs Bootstrap's JS, which the admin layout loads.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $params
 * @var string $message
 * @var string $variant success, danger, warning or info
 */
if (!isset($params['escape']) || $params['escape'] !== false) {
    $message = h($message);
}
$urgent = in_array($variant, ['danger', 'warning'], true);
?>
<div class="alert alert-<?= h($variant) ?> alert-dismissible fade show" role="<?= $urgent ? 'alert' : 'status' ?>">
    <?= $message ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
