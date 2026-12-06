<?php
declare(strict_types=1);

namespace App\Error;

use Cake\Error\Renderer\WebExceptionRenderer;
use Cake\Http\Response;

/**
 * CakePHP's exception renderer, with one change: when rendering the error page fails and CakePHP
 * falls back to its "safe" page, the site's theme is dropped too, so the fallback uses the app's
 * plain error layout instead of failing again in the same theme template.
 */
class AppExceptionRenderer extends WebExceptionRenderer
{
    protected function _outputMessageSafe(string $template): Response
    {
        $this->controller->viewBuilder()->setTheme(null);

        return parent::_outputMessageSafe($template);
    }
}
