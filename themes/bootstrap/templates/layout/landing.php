<?php
/**
 * Landing page: no title block; a hero spans the window, everything after it sits in the same
 * column as the default layout's, centered.
 *
 * @var \App\View\AppView $this
 */
$body = '<main id="content" class="site-main layout-landing">' . $this->fetch('content') . '</main>';
echo $this->element('document', ['body' => $body, 'bodyClass' => 'layout-landing']);
