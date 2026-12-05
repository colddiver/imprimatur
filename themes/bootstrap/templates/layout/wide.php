<?php
/**
 * Wide page: full width, for galleries and tables.
 *
 * @var \App\View\AppView $this
 */
$body = '<main id="content" class="site-main layout-wide container-fluid px-lg-5">' . $this->fetch('content') . '</main>';
echo $this->element('document', ['body' => $body, 'bodyClass' => 'layout-wide']);
