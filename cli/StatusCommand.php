<?php
namespace Grav\Plugin\Console;

use Grav\Common\Grav;
use Grav\Console\ConsoleCommand;
use Grav\Plugin\SupaBird\ApiException;
use Grav\Plugin\SupaBird\Client;
use Grav\Plugin\SupaBird\Ledger;

/** bin/plugin supabird status : test the connection and list the pages already sent. */
class StatusCommand extends ConsoleCommand
{
    protected function configure(): void
    {
        $this->setName('status')->setDescription('Test the SupaBird connection and list the pages already sent');
    }

    protected function serve(): int
    {
        foreach (array('ApiException', 'Client', 'Ledger', 'Publisher') as $class) {
            require_once dirname(__DIR__) . '/classes/' . $class . '.php';
        }
        $io = $this->getIO();
        $grav = Grav::instance();
        if (method_exists($this, 'initializePlugins')) {
            $this->initializePlugins();
        }
        $client = new Client($grav['config']->get('plugins.supabird.api_key'), getenv('SUPABIRD_API_URL') ?: null);
        $ok = 0;
        try {
            $me = $client->me();
            $io->success('Connected to SupaBird' . (!empty($me['plan']) ? ' (plan: ' . $me['plan'] . ')' : '') . '.');
        } catch (ApiException $e) {
            $io->error($e->getMessage());
            $ok = 1;
        }
        $file = $grav['locator']->findResource('user://data', true, true) . '/supabird/sent.json';
        foreach ((new Ledger($file))->all() as $entry) {
            $io->writeln(sprintf('%s  %s  %s', $entry['at'], $entry['route'], !empty($entry['ok']) ? $entry['action'] : 'failed: ' . $entry['message']));
        }

        return $ok;
    }
}
