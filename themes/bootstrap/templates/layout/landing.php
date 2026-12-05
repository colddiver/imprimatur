<?php
/**
 * Landing page: no title block, the content (usually a hero first) spans the width.
 *
 * @var \App\View\AppView $this
 */
$body = '<main id="content" class="site-main layout-landing">' . $this->fetch('content') . '</main>';
echo $this->element('document', ['body' => $body, 'bodyClass' => 'layout-landing']);
