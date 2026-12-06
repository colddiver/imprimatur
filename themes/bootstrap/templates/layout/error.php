<?php
/**
 * Error pages on the public site (CakePHP renders templates/Error/ with this layout): the site's
 * header, footer and look around a short message. Only used when the ErrorController could load
 * the site; otherwise the app's plain error layout is used.
 *
 * @var \App\View\AppView $this
 */
$body = '<main id="content" class="site-main layout-default layout-error container">' . $this->fetch('content') . '</main>';
echo $this->element('document', ['body' => $body, 'bodyClass' => 'layout-default layout-error']);
