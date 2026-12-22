<?php
namespace Grav\Plugin\SupaBird;

/** Remembers which pages were already sent, so a page is sent once. A JSON file under user/data/supabird. */
class Ledger
{
    private $file;

    public function __construct($file)
    {
        $this->file = $file;
    }

    /**
     * Held from "was it sent?" to writing the answer down, so two saves at the same moment send once.
     *
     * @return resource|null pass it to unlock()
     */
    public function lock()
    {
        $dir = dirname($this->file);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }
        $handle = fopen($this->file . '.lock', 'c');
        if ($handle) {
            flock($handle, LOCK_EX);
        }

        return $handle ?: null;
    }

    public function unlock($handle)
    {
        if ($handle) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function all()
    {
        $data = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;

        return is_array($data) ? $data : array();
    }

    public function get($key)
    {
        $all = $this->all();

        return isset($all[$key]) ? $all[$key] : null;
    }

    public function set($key, array $entry)
    {
        $dir = dirname($this->file);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }
        $all = $this->all();
        $all[$key] = $entry;
        file_put_contents($this->file, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}
