<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Contact\ContactService;
use App\Notification\NotificationService;
use App\Payment\StripeClient;
use App\Service\AdminBadges;
use App\Service\LanguageService;
use App\Service\PageCacheService;
use App\Service\SettingsService;
use App\Service\SiteIconException;
use App\Service\SiteIconService;
use App\Site\Languages;
use App\Site\SiteRenderer;
use App\Site\SiteStateFactory;
use App\Theme\ThemeColors;
use App\Theme\ThemeRegistry;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Mailer\Mailer;
use Cake\Validation\Validation;
use InvalidArgumentException;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;
use Throwable;

/**
 * Site settings (name, tagline, footer, icon, theme, contact form). Applied immediately; the page
 * cache is rebuilt.
 */
class SettingsController extends AdminController
{
    public function index(): ?Response
    {
        $settings = new SettingsService();
        $icon = new SiteIconService();
        if ($this->request->is('post')) {
            $upload = $this->request->getData('site_icon');
            if ($upload instanceof UploadedFileInterface && $upload->getError() === UPLOAD_ERR_OK) {
                $tmp = (string)tempnam(TMP, 'icon');
                try {
                    $upload->moveTo($tmp);
                    $icon->install($tmp);
                    $this->audit('settings.icon');
                } catch (SiteIconException $e) {
                    $this->Flash->error($e->getMessage());

                    return $this->redirect('/admin/settings');
                } finally {
                    if (is_file($tmp)) {
                        unlink($tmp);
                    }
                }
            } elseif ($this->request->getData('site_icon_reset')) {
                $icon->reset();
                $this->audit('settings.icon', null, ['reset' => true]);
            }

            $values = [];
            foreach (SettingsService::TEXTS as $name) {
                $values[$name] = mb_substr(trim((string)$this->request->getData($name)), 0, 300);
            }
            // Fields the form didn't send keep their value.
            if ($this->request->getData('languages') !== null) {
                try {
                    $languages = Languages::parse((string)$this->request->getData('languages'));
                    $problem = (new LanguageService())->problem($languages);
                } catch (InvalidArgumentException $e) {
                    $problem = $e->getMessage();
                }
                if ($problem !== null) {
                    $this->Flash->error($problem . ' Nothing was saved.');

                    return $this->redirect('/admin/settings#languages');
                }
                $values['languages'] = (string)$languages;
            }
            $posted = $this->request->getData('site_texts');
            if (is_array($posted)) {
                $texts = $settings->texts();
                foreach ($settings->languages()->others() as $code) {
                    foreach (SettingsService::TEXTS as $name) {
                        $texts[$code][$name] = mb_substr(trim((string)($posted[$code][$name] ?? '')), 0, 300);
                    }
                    $texts[$code] = array_filter($texts[$code], fn(string $text): bool => $text !== '');
                }
                $texts = array_filter($texts);
                $values['site_texts'] = $texts === [] ? '' : (string)json_encode($texts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
            $values['publish_by_other'] = $this->request->getData('publish_by_other') ? '1' : '';
            $values['payments_enabled'] = $this->request->getData('payments_enabled') ? '1' : '';
            $period = (string)$this->request->getData('payments_new_period');
            $values['payments_new_period'] = isset(AdminBadges::PAYMENT_PERIODS[$period]) ? $period : 'week';

            $contactEmail = trim((string)$this->request->getData('contact_email'));
            if ($contactEmail !== '' && (mb_strlen($contactEmail) > 254 || !Validation::email($contactEmail))) {
                $this->Flash->error('The address for contact form messages isn\'t a valid email address. Nothing was saved.');

                return $this->redirect('/admin/settings');
            }
            $values['contact_email'] = $contactEmail;
            $days = (int)$this->request->getData('contact_retention_days');
            $values['contact_retention_days'] = (string)($days >= 1 && $days <= 3650 ? $days : ContactService::DEFAULT_RETENTION_DAYS);

            // Where each notification goes. A channel that isn't configured can't be ticked (its
            // boxes are disabled), so it keeps what was chosen before.
            $notifications = new NotificationService();
            $available = ['email' => $notifications->mailEnabled(), 'telegram' => $notifications->enabled()];
            $posted = (array)$this->request->getData('notify');
            foreach (array_keys(NotificationService::EVENTS) as $event) {
                $ticked = array_map('strval', (array)($posted[$event] ?? []));
                $before = $notifications->chosen($event);
                $channels = array_filter(
                    NotificationService::CHANNELS,
                    fn(string $c): bool => $available[$c] ? in_array($c, $ticked, true) : in_array($c, $before, true),
                );
                $values['notify_' . $event] = implode(',', $channels);
            }
            $theme = (string)$this->request->getData('theme');
            $values['theme'] = isset(ThemeRegistry::all()[$theme]) ? $theme : (string)$settings->get('theme');

            // The active theme's colours: kept only when they read well (ThemeColors::problem()).
            $active = ThemeRegistry::active();
            $colors = new ThemeColors($active, []);
            $chosen = [];
            foreach ($active->colors as $key => $color) {
                $value = strtolower(trim((string)$this->request->getData('color_' . $key)));
                if ($this->request->getData('color_' . $key . '_reset') || $value === '' || $value === $color['default']) {
                    continue;
                }
                $problem = $colors->problem($key, $value);
                if ($problem !== null) {
                    $this->Flash->error($problem . ' Nothing was saved.');

                    return $this->redirect('/admin/settings#colors');
                }
                $chosen[$key] = $value;
            }
            $all = json_decode((string)$settings->get('theme_colors'), true);
            $all = is_array($all) ? $all : [];
            if ($chosen === []) {
                unset($all[$active->folder]);
            } else {
                $all[$active->folder] = $chosen;
            }
            $values['theme_colors'] = $all === [] ? '' : (string)json_encode($all, JSON_UNESCAPED_SLASHES);

            $changed = [];
            foreach ($values as $name => $value) {
                if ($value !== (string)$settings->get($name)) {
                    $settings->set($name, $value);
                    $changed[] = $name;
                }
            }
            if ($changed !== []) {
                $this->audit('settings.update', null, ['changed' => $changed]);
            }
            (new PageCacheService())->rebuild((new SiteStateFactory())->published());
            $this->Flash->success('Settings saved; the site is updated.');

            return $this->redirect('/admin/settings');
        }
        $this->set('settings', $settings->all());
        $this->set('languages', $settings->languages());
        $this->set('siteTexts', $settings->texts());
        $this->set('iconCustom', $icon->isCustom());
        $this->set('themes', ThemeRegistry::all());
        $this->set('activeTheme', ThemeRegistry::active()->folder);
        $this->set('colors', SiteRenderer::colors(ThemeRegistry::active(), $settings)->values());
        $this->set('colorSpecs', ThemeRegistry::active()->colors);
        $this->set('mailEnabled', (bool)Configure::read('Imprimatur.mail.enabled'));
        $notifications = new NotificationService();
        $this->set('telegramEnabled', $notifications->enabled());
        $this->set('notify', array_combine(
            array_keys(NotificationService::EVENTS),
            array_map(fn(string $event): array => $notifications->chosen($event), array_keys(NotificationService::EVENTS)),
        ));
        $this->set('stripeConfigured', StripeClient::fromConfig() !== null);
        $this->set('iconVersion', $icon->version());

        return null;
    }

    /**
     * Sends a test email to the signed-in Admin.
     */
    public function testEmail(): ?Response
    {
        $this->request->allowMethod('post');
        $email = (string)($this->currentUser()['email'] ?? '');
        if (!Configure::read('Imprimatur.mail.enabled')) {
            $this->Flash->error('Email isn\'t configured (SMTP_URL).');
        } elseif ($email === '') {
            $this->Flash->error('Your account has no email address.');
        } else {
            try {
                (new Mailer('default'))
                    ->setTo($email)
                    ->setSubject('Test from Imprimatur')
                    ->deliver("Email from Imprimatur works: password reset links will reach you.\n");
                $this->Flash->success(sprintf('Test email sent to %s.', $email));
            } catch (Throwable $e) {
                $this->Flash->error('The email wasn\'t sent: ' . $e->getMessage());
            }
        }

        return $this->redirect('/admin/settings');
    }

    /**
     * Sends a test message to the Telegram chat.
     */
    public function testTelegram(): ?Response
    {
        $this->request->allowMethod('post');
        try {
            (new NotificationService())->test((string)($this->currentUser()['username'] ?? 'an admin'));
            $this->Flash->success('Test message sent to Telegram.');
        } catch (RuntimeException $e) {
            $this->Flash->error($e->getMessage());
        }

        return $this->redirect('/admin/settings');
    }
}
