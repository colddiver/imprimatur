<?php
/**
 * A guide in chapters: the title block, then the contents beside the text across the container's
 * whole width (the text column alone would leave the contents too little room).
 *
 * @var \App\View\AppView $this
 */
$body = '<main id="content" class="site-main layout-manual container">' . $this->fetch('content') . '</main>';
echo $this->element('document', ['body' => $body, 'bodyClass' => 'layout-manual']);
