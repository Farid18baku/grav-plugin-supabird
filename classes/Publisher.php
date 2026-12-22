<?php
namespace Grav\Plugin\SupaBird;

/**
 * The rules: which saved page is a newly published blog page, what the post says, and what is sent.
 * Plain PHP with no Grav classes, so it is tested on its own.
 */
class Publisher
{
    /** Networks that accept a text-only post. Instagram and TikTok need an image or video, so they are not offered. */
    const NETWORKS = array('x', 'linkedin', 'threads', 'bluesky');

    private $config;
    private $ledger;
    private $client;

    public function __construct(array $config, Ledger $ledger, Client $client)
    {
        $this->config = $config;
        $this->ledger = $ledger;
        $this->client = $client;
    }

    /** `published` in a page header: published unless the header says otherwise. */
    public static function isPublished($header)
    {
        $header = (array) $header;
        if (!array_key_exists('published', $header)) {
            return true;
        }
        $value = $header['published'];

        return !($value === false || $value === 0 || $value === '0' || $value === 'false');
    }

    /** Is the route below one of the chosen sections? No sections chosen means every page. */
    public static function inSections($route, $sections)
    {
        $clean = array();
        foreach ((array) $sections as $section) {
            // The admin's list field saves either plain strings or rows with a "value".
            if (is_array($section)) {
                $section = isset($section['value']) ? $section['value'] : '';
            }
            if (trim((string) $section) !== '') {
                $clean[] = trim((string) $section);
            }
        }
        if (!$clean) {
            return true;
        }
        $route = '/' . trim((string) $route, '/');
        foreach ($clean as $section) {
            $prefix = '/' . trim($section, '/');
            if ($prefix === '/') {
                if ($route !== '/') {
                    return true;
                }
            } elseif (strpos($route, $prefix . '/') === 0) {
                return true;
            }
        }

        return false;
    }

    /** Does the page go live later (`publish_date` in the future)? */
    public static function isFutureDated($header, $now)
    {
        $header = (array) $header;
        if (empty($header['publish_date'])) {
            return false;
        }
        $date = $header['publish_date'];
        $time = is_int($date) ? $date : ($date instanceof \DateTimeInterface ? $date->getTimestamp() : strtotime((string) $date));

        return $time && $time > $now;
    }

    public static function postText($template, array $values)
    {
        $template = trim((string) $template) !== '' ? (string) $template : "{title}\n\n{url}";
        $replace = array();
        foreach (array('title', 'url', 'summary') as $name) {
            $replace['{' . $name . '}'] = isset($values[$name]) ? trim((string) $values[$name]) : '';
        }
        $text = strtr(str_replace(array("\r\n", '\n'), "\n", $template), $replace);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * @param array $page         route, key, title, url, summary, header
     * @param bool  $wasPublished whether the page was already published before this save
     * @return array|null null when there is nothing to do, else array('ok' => bool, 'message' => string)
     */
    public function handle(array $page, $wasPublished)
    {
        $header = isset($page['header']) ? (array) $page['header'] : array();
        $own = isset($header['supabird']) ? $header['supabird'] : null;
        $sections = isset($this->config['sections']) ? $this->config['sections'] : array();
        if ($own === false || !self::isPublished($header) || !self::inSections($page['route'], $sections)) {
            return null;
        }
        $lock = $this->ledger->lock();
        try {
            return $this->send($page, $header, $own, $wasPublished);
        } finally {
            $this->ledger->unlock($lock);
        }
    }

    private function send(array $page, array $header, $own, $wasPublished)
    {
        $sent = $this->ledger->get($page['key']);
        if ($sent && (!empty($sent['ok']) || !empty($sent['unsure']))) {
            return null; // once per page; "unsure" = it may have arrived, and SupaBird can't spot a repeat
        }
        if ($wasPublished && !$sent) {
            return null; // an edit of a page that was already live, not a publication
        }

        $template = is_array($own) && !empty($own['text']) ? $own['text'] : (isset($this->config['post_text']) ? $this->config['post_text'] : '');
        $body = array('text' => self::postText($template, $page));
        if (!empty($this->config['social_set'])) {
            $body['social_set'] = trim((string) $this->config['social_set']);
        }
        $networks = array_values(array_intersect(self::NETWORKS, $this->chosenNetworks()));
        if ($networks) {
            $body['networks'] = $networks;
        }

        $schedule = isset($this->config['mode']) && $this->config['mode'] === 'schedule';
        $message = 'Saved to your SupaBird drafts.';
        if ($schedule && self::isFutureDated($header, time())) {
            $schedule = false; // a slot could come before the page is live
            $message = 'This page goes live later, so it was saved to your drafts instead of scheduled.';
        }
        try {
            if ($schedule) {
                try {
                    $answer = $this->client->schedule($body);
                    $message = 'Scheduled in the next free slot of your SupaBird calendar.';
                } catch (ApiException $e) {
                    if ($e->getErrorCode() !== 'no_free_slot') {
                        throw $e;
                    }
                    $schedule = false;
                    $answer = $this->client->createDraft($body);
                    $message = 'No free posting slot in SupaBird, so it was saved to your drafts.';
                }
            } else {
                $answer = $this->client->createDraft($body);
            }
        } catch (ApiException $e) {
            // A lost answer or a server error: the draft or post may exist, so it is not sent again.
            $unsure = $e->getErrorCode() === 'no_answer' || $e->getStatus() >= 500;
            $error = $e->getMessage() . ($unsure ? ' Check SupaBird: it may have arrived. It will not be sent again.' : '');
            $this->ledger->set($page['key'], array('ok' => false, 'unsure' => $unsure, 'route' => $page['route'], 'at' => gmdate('c'), 'message' => $error));

            return array('ok' => false, 'message' => 'SupaBird: ' . $error);
        }
        $this->ledger->set($page['key'], array(
            'ok' => true,
            'route' => $page['route'],
            'at' => gmdate('c'),
            'action' => $schedule ? 'schedule' : 'draft',
            'id' => isset($answer['id']) ? $answer['id'] : (isset($answer['job_id']) ? $answer['job_id'] : null),
        ));

        return array('ok' => true, 'message' => 'SupaBird: ' . $message);
    }

    private function chosenNetworks()
    {
        $networks = isset($this->config['networks']) ? (array) $this->config['networks'] : array();
        // Admin checkboxes save either a list of names or a map of name => true.
        $names = array();
        foreach ($networks as $key => $value) {
            if (is_string($key)) {
                if ($value && $value !== 'false') {
                    $names[] = $key;
                }
            } else {
                $names[] = (string) $value;
            }
        }

        return $names;
    }
}
