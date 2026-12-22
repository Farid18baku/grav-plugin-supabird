<?php
namespace Grav\Plugin;

use Grav\Common\Plugin;
use Grav\Plugin\SupaBird\Client;
use Grav\Plugin\SupaBird\Ledger;
use Grav\Plugin\SupaBird\Publisher;
use RocketTheme\Toolbox\Event\Event;

/**
 * SupaBird: when a blog page is published, save a draft of the post in SupaBird (or schedule it).
 *
 * The classic admin (Grav 1.7) and Admin 2 (through the API plugin, Grav 2) both fire onAdminSave before a page is
 * written and onAdminAfterSave after it, so the two handlers below cover both. Admin 2's requests are not "isAdmin()",
 * so they are subscribed here rather than enabled for the admin only.
 */
class SupabirdPlugin extends Plugin
{
    /** @var array page object or route => was it published before this save */
    private $before = array();

    public static function getSubscribedEvents()
    {
        return array(
            'onPluginsInitialized' => array('onPluginsInitialized', 0),
            'onAdminSave' => array('onAdminSave', -100),
            'onAdminAfterSave' => array('onAdminAfterSave', 0),
            'onTwigSiteVariables' => array('onTwigSiteVariables', 1000),
        );
    }

    public function onPluginsInitialized()
    {
        foreach (array('ApiException', 'Client', 'Ledger', 'Publisher') as $class) {
            require_once __DIR__ . '/classes/' . $class . '.php';
        }
    }

    /** Keep the key away from page templates: visitors must never see it. */
    public function onTwigSiteVariables()
    {
        if (!$this->isAdmin()) {
            $this->config->set('plugins.supabird.api_key', '');
        }
    }

    /** Before the page is written: remember whether it was already live. */
    public function onAdminSave(Event $event)
    {
        $page = $this->pageFrom($event);
        if ($page) {
            $was = $this->wasPublished($page);
            foreach ($this->idsOf($page) as $id) {
                $this->before[$id] = $was;
            }
        }
    }

    public function onAdminAfterSave(Event $event)
    {
        $page = $this->pageFrom($event);
        if (!$page) {
            return;
        }
        $ids = $this->idsOf($page);
        $known = array_intersect_key($this->before, array_flip($ids));
        if (!$known) {
            return; // no "before" state (a copy, for instance): nothing was published by this save
        }
        $wasPublished = reset($known);
        $this->before = array_diff_key($this->before, array_flip($ids));

        // A problem here must never stop the page from being saved.
        try {
            $this->publish($page, $wasPublished);
        } catch (\Throwable $e) {
            $this->grav['log']->error('SupaBird: ' . $e->getMessage());
        }
    }

    private function publish($page, $wasPublished)
    {
        $config = (array) $this->config->get('plugins.supabird');
        // The classic admin's header is an object with toArray(); casting that one would hide `published: false`.
        $header = $page->header();
        $header = is_object($header) && method_exists($header, 'toArray') ? $header->toArray() : (array) $header;
        // Not $page->routable(): the classic admin's object for a page it just created still says false.
        if (empty($config['enabled']) || empty($config['api_key']) || $page->isModule()
            || (isset($header['routable']) && !$header['routable'])) {
            return;
        }
        $language = method_exists($page, 'language') ? (string) $page->language() : '';
        $route = (string) ($page->rawRoute() ?: $page->route());
        $summary = isset($header['summary']) && is_string($header['summary'])
            ? $header['summary']
            : (isset($header['metadata']['description']) ? (string) $header['metadata']['description'] : '');

        $result = $this->publisher($config)->handle(array(
            'route' => $route,
            'key' => $route . ($language !== '' ? '|' . $language : ''),
            'title' => (string) $page->title(),
            'url' => (string) $page->url(true, true),
            'summary' => $summary,
            'header' => $header,
        ), $wasPublished);

        if (!$result) {
            return;
        }
        if ($result['ok']) {
            $this->grav['log']->info($result['message'] . ' Page: ' . $route);
        } else {
            $this->grav['log']->warning($result['message'] . ' Page: ' . $route);
        }
        if (isset($this->grav['messages'])) {
            $this->grav['messages']->add($result['message'], $result['ok'] ? 'info' : 'error'); // shown by the classic admin
        }
    }

    private function publisher(array $config)
    {
        $file = $this->grav['locator']->findResource('user://data', true, true) . '/supabird/sent.json';

        return new Publisher($config, new Ledger($file), new Client($config['api_key'], getenv('SUPABIRD_API_URL') ?: null));
    }

    private function pageFrom(Event $event)
    {
        $object = isset($event['object']) ? $event['object'] : (isset($event['page']) ? $event['page'] : null);

        return $object instanceof \Grav\Common\Page\Interfaces\PageInterface ? $object : null;
    }

    /**
     * The two events name the page by the same object, route or file. No one of them is always there: a page Admin 2
     * is creating is two different objects with no route before the save, and the classic admin's has no file yet.
     */
    private function idsOf($page)
    {
        $language = method_exists($page, 'language') ? (string) $page->language() : '';
        $route = (string) ($page->rawRoute() ?: $page->route());
        $ids = array('object:' . spl_object_hash($page));
        if ($route !== '') {
            $ids[] = 'route:' . $route . '|' . $language;
        }
        if ((string) $page->filePath() !== '') {
            $ids[] = 'file:' . $page->filePath();
        }

        return $ids;
    }

    private function folderOf($page)
    {
        return rtrim(dirname((string) $page->filePath()), '/');
    }

    /** Reads the file as it is on disk now, before this save. A page with no file yet is new. */
    private function wasPublished($page)
    {
        $files = array();
        $original = method_exists($page, 'getOriginal') ? $page->getOriginal() : null;
        if ($original && $original !== $page) {
            $files[] = (string) $original->filePath();
        }
        $files[] = (string) $page->filePath();
        if ((string) $page->filePath() === '') {
            return false; // no file yet: a new page
        }
        // The template changed (default.md -> item.md): the folder already holds the page under its old name.
        $files = array_merge($files, glob($this->folderOf($page) . '/*.md') ?: array());

        clearstatcache();
        foreach ($files as $file) {
            if ($file !== '' && is_file($file)) {
                // Read the bytes: Grav's cached file object can already hold the header that is about to be saved.
                $head = preg_match('/^(?:\xEF\xBB\xBF)?---\R(.*?)\R---/s', (string) file_get_contents($file), $m) ? $m[1] : '';
                try {
                    $header = \Grav\Common\Yaml::parse($head);
                } catch (\Throwable $e) {
                    return true; // can't tell: better to send nothing than an old page
                }

                return Publisher::isPublished($header);
            }
        }

        return false;
    }
}
