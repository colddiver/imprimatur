<?php
/**
 * Wide page: the whole window, for galleries and big tables. No column, no line-length limit.
 *
 * @var \App\View\AppView $this
 */
$body = '<main id="content" class="site-main layout-wide container-fluid px-lg-5">' . $this->fetch('content') . '</main>';
echo $this->element('document', ['body' => $body, 'bodyClass' => 'layout-wide']);
