<?php

declare(strict_types=1);

namespace bitrule\services\broker;

use bitrule\services\Service;
use pmmp\thread\ThreadSafeArray;
use pocketmine\network\mcpe\protocol\serializer\PacketSerializer;
use pocketmine\plugin\PluginBase;
use pocketmine\Server;
use pocketmine\snooze\SleeperHandlerEntry;
use pocketmine\thread\Thread;
use Predis\Client;
use RuntimeException;
use function count;
use function explode;
use function is_file;
use function is_string;

final class MessageBrokerThread extends Thread {

    /**
     * Let know if we are running
     *
     * @var bool $running
     */
    private bool $running = true;

    /**
     * @param string              $address
     * @param string              $password
     * @param string              $channel
     * @param string              $autoloaderPath
     * @param ThreadSafeArray     $threadToMainBuffer
     * @param SleeperHandlerEntry $sleeperHandlerEntry
     */
    public function __construct (
        private readonly string          $address,
        private readonly string          $password,
        private readonly string          $channel,
        private readonly string          $autoloaderPath,
        private readonly SleeperHandlerEntry  $sleeperHandlerEntry,
        private ThreadSafeArray $threadToMainBuffer
    ) {}

    /**
     * Runs code on the thread.
     */
    protected function onRun(): void {
        require $this->autoloaderPath;

        $redis = new Client(self::wrapAuthData($this->address, $this->password));
        $redis->connect();

        if (!$redis->isConnected()) {
            throw new RuntimeException('Failed to connect to Redis');
        }

        $pubSub = $redis->pubSubLoop();
        if ($pubSub === null) {
            throw new RuntimeException('Failed to create PubSubLoop');
        }

        $pubSub->subscribe($this->channel);

        $notifier = $this->sleeperHandlerEntry->createNotifier();
        foreach ($pubSub as $message) {
            if (!$this->running) {
                unset($pubSub, $message);

                continue;
            }

            if ($message->kind === 'message') {
                $this->threadToMainBuffer[] = $message->payload;
                $notifier->wakeupSleeper();
            }
        }

        echo 'Bye' . PHP_EOL;
    }

    public function shutdown(): void {
        $this->running = false;
    }

    /**
     * @param PluginBase $plugin
     *
     * @return self
     */
    public static function create(PluginBase $plugin): self {
        if (!$plugin->isEnabled()) {
            throw new RuntimeException('Plugin is not enabled');
        }

        $config = $plugin->getConfig();
        $address = $config->getNested('redis.address');
        if (!is_string($address)) {
            throw new RuntimeException('Invalid address');
        }

        $password = $config->getNested('redis.password');
        if (!is_string($password)) {
            throw new RuntimeException('Invalid password');
        }

        $channel = $config->getNested('redis.channel');
        if (!is_string($channel)) {
            throw new RuntimeException('Invalid channel');
        }

        $bootstrap = 'phar://' . Server::getInstance()->getPluginPath() . $plugin->getName() . '.phar/vendor/autoload.php';
        if (!is_file($bootstrap)) {
            throw new RuntimeException('Could not find autoload.php in plugin phar, directory: ' . $bootstrap);
        }

        $threadToMainBuffer = new ThreadSafeArray();

        $sleeperHandlerEntry = Server::getInstance()->getTickSleeper()->addNotifier(function () use($threadToMainBuffer): void {
            while (($buffer = $threadToMainBuffer->shift()) !== null) {
                if (!is_string($buffer)) {
                    throw new RuntimeException('Invalid buffer');
                }

                $packetSerializer = PacketSerializer::decoder($buffer, 0);

                $packet = Service::getInstance()->getPacketByPid($pid = $packetSerializer->getInt());
                if ($packet === null) {
                    throw new RuntimeException('Packet for PID ' . $pid . ' not found');
                }

                $packet->decode($packetSerializer);
                $packet->onHandle();
            }
        });

        return new self(
            $address,
            $password,
            $channel,
            $bootstrap,
            $sleeperHandlerEntry,
            $threadToMainBuffer
        );
    }

    /**
     * @param string $address
     * @param string $password
     *
     * @return array
     */
    public static function wrapAuthData(string $address, string $password): array {
        $addressSplit = explode(':', $address);
        if (count($addressSplit) < 1) {
            throw new RuntimeException('Invalid address');
        }

        $authData = [
        	'scheme' => 'tcp',
        	'host' => $addressSplit[0],
        	'port' => $addressSplit[1] ?? 6379,
        	'read_write_timeout' => -1
        ];
        if ($password !== '') $authData['password'] = $password;

        return $authData;
    }
}