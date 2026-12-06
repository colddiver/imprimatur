<?php
/**
 * Standard page: title block, then a column of up to 1140px at the container's left edge;
 * running text inside it stops at a readable line length (--imp-column-width, --imp-text-width).
 *
 * @var \App\View\AppView $this
 */
$body = '<main id="content" class="site-main layout-default container">' . $this->fetch('content') . '</main>';
echo $this->element('document', ['body' => $body, 'bodyClass' => 'layout-default']);
