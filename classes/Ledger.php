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
