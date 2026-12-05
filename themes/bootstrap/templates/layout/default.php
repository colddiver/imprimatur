<?php
/**
 * Standard page: readable text width.
 *
 * @var \App\View\AppView $this
 */
$body = '<main id="content" class="site-main layout-default container">' . $this->fetch('content') . '</main>';
echo $this->element('document', ['body' => $body, 'bodyClass' => 'layout-default']);
