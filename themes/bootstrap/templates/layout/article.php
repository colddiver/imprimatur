<?php
/**
 * A post: the title block with its date and tags, then the text at a reading width.
 *
 * @var \App\View\AppView $this
 */
$body = '<main id="content" class="site-main layout-article container">' . $this->fetch('content') . '</main>';
echo $this->element('document', ['body' => $body, 'bodyClass' => 'layout-article']);
