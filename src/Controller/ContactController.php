<?php
declare(strict_types=1);

namespace App\Controller;

use App\Contact\ContactService;
use App\Network\ClientIp;
use App\Site\SiteLocale;
use App\Site\SiteNode;
use App\Site\SiteRenderer;
use App\Site\SiteState;
use App\Site\SiteStateFactory;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Response;

/**
 * The contact form's public routes, one of the site's few public writes (both doors; the
 * other is payments, PaymentsController):
 *
 *   GET  /_contact/challenge   a proof-of-work challenge for the form's spam check (JSON)
 *   POST /_contact             a submission; on success, 303 to the "thank you"
 *   GET  /_contact/sent/{id}   page {id} with its form replaced by the "thank you"
 *
 * Page slugs can't contain "_", so no page can take these paths. The form is on cached pages,
 * which can't carry a session's CSRF token: the signed, single-use challenge plays that part
 * (a page on another site can't read it), along with a same-origin check on the post.
 */
class ContactController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->autoRender = false;
    }

    public function challenge(): Response
    {
        $this->request->allowMethod('get');

        return $this->private($this->response)
            ->withType('json')
            ->withStringBody((string)json_encode((new ContactService())->guard()->challenge(), JSON_UNESCAPED_SLASHES));
    }

    public function send(): Response
    {
        $this->request->allowMethod('post');
        $state = (new SiteStateFactory())->live();
        $node = $this->formPage($state, $this->request->getData('page'));
        if ($node === null) {
            return $this->private($this->response->withStatus(404)->withType('html'))
                ->withStringBody((new SiteRenderer())->notFound($state));
        }

        return SiteLocale::in($state->language($node), fn(): Response => $this->submit($state, $node));
    }

    /**
     * Runs in the page's language, which the messages shown on it are in.
     */
    private function submit(SiteState $state, SiteNode $node): Response
    {
        if (!$this->sameOrigin()) {
            return $this->page($state, $node, 403, [
                'status' => 'invalid',
                'notice' => __('The message wasn\'t sent: the form must be sent from this site\'s own page.'),
            ]);
        }

        $data = (array)$this->request->getData();
        /** @var list<string> $proxies */
        $proxies = (array)Configure::read('Imprimatur.trustedProxies', []);
        $ip = ClientIp::of($this->request, $proxies);
        $result = (new ContactService())->submit($data, $ip, $node->id);
        if ($result->looksSent()) {
            return $this->private($this->response->withStatus(303)->withLocation('/_contact/sent/' . $node->id));
        }

        return $this->page($state, $node, $result->status === 'limited' ? 429 : 422, $result->formState());
    }

    public function sent(string $id): Response
    {
        $state = (new SiteStateFactory())->live();
        $node = $this->formPage($state, $id);
        if ($node === null) {
            return $this->private($this->response->withStatus(404)->withType('html'))
                ->withStringBody((new SiteRenderer())->notFound($state));
        }

        return $this->page($state, $node, 200, ['status' => 'sent']);
    }

    /**
     * A live page with a contact form on it.
     */
    private function formPage(SiteState $state, mixed $id): ?SiteNode
    {
        if (!is_scalar($id) || !preg_match('/^\d{1,10}$/', (string)$id)) {
            return null;
        }
        $node = $state->node((int)$id);
        if ($node === null || !$node->hasContent() || !preg_match('/^:{2,}contact-form\b/m', $node->body)) {
            return null;
        }

        return $node;
    }

    /**
     * @param array<string, mixed> $form
     */
    private function page(SiteState $state, SiteNode $node, int $status, array $form): Response
    {
        $html = (new SiteRenderer())->page($state, $node, '', null, $form)->html;

        return $this->private($this->response->withStatus($status)->withType('html'))
            ->withHeader('X-Robots-Tag', 'noindex')
            ->withStringBody($html);
    }

    /**
     * Browsers say where a form was posted from (Origin, or at least Referer). When they do, it
     * must be this host. A post with neither still needs a valid challenge.
     */
    private function sameOrigin(): bool
    {
        $host = strtolower($this->request->getUri()->getHost());
        $origin = $this->request->getHeaderLine('Origin');
        if ($origin === '') {
            $origin = $this->request->getHeaderLine('Referer');
            if ($origin === '') {
                return true;
            }
        }
        $from = parse_url($origin, PHP_URL_HOST);

        return is_string($from) && strtolower($from) === $host;
    }

    private function private(Response $response): Response
    {
        return $response->withHeader('Cache-Control', 'no-store');
    }
}
