<?php

declare(strict_types=1);

namespace bitrule\services;

use bitrule\gorufus\object\query\PlayerState;
use bitrule\services\broker\AbstractPacket;
use bitrule\services\broker\MessageBrokerThread;
use bitrule\services\listener\PlayerLoginListener;
use Exception;
use InvalidArgumentException;
use libasynCurl\Curl;
use pmmp\thread\Thread;
use pocketmine\plugin\PluginBase;
use pocketmine\Server;
use pocketmine\utils\SingletonTrait;
use function is_file;
use function is_string;
use function strtolower;

final class Service {
    use SingletonTrait {
        setInstance as private;
        reset as private;
    }

    // API URL
    public const URL = 'http://play.hyrium.com:3000/api';

    public const PLAYER_NOT_FOUND_RESPONSE = 'Player not found';

    public const PLAYER_QUERY_XUID = '?xuid=';
    public const PLAYER_QUERY_NAME = '?name=';
    public const PLAYER_QUERY_STATE = '&state=';

    // HTTP status codes
    public const CODE_OK = 200;
    public const CODE_BAD_REQUEST = 400;
    public const CODE_FORBIDDEN = 401;
    public const CODE_UNAUTHORIZED = 403;
    public const CODE_NOT_FOUND = 404;
    public const CODE_INTERNAL_SERVER_ERROR = 500;
    public const CODE_BAD_REQUEST_GATEWAY = 502;

    /**
     * Let know if the service is loaded
     *
     * @var bool $loaded
     */
    private bool $loaded = false;
    /**
     * The server id is used to identify the server
     * this created using address and port
     *
     * @var string|null $serverId
     */
    private ?string $serverId = null;

    /** @var string[] */
    private array $failedRequests = [];
    /**
     * The message broker thread
     * for handling Redis pub/sub
     *
     * @var MessageBrokerThread|null
     */
    private ?MessageBrokerThread $messageBrokerThread = null;
    /**
     * @var array<int, AbstractPacket>
     */
    private array $packetsPool = [];

    private array $defaultHeaders = [
    	'Content-Type: application/json'
    ];

    /**
     * @param PluginBase $plugin
     */
    public function load(PluginBase $plugin): void {
        if ($this->loaded) {
            $plugin->getLogger()->warning('Service is already loaded!');

            return;
        }

        $this->loaded = true;

        $bootstrap = 'phar://' . Server::getInstance()->getPluginPath() . $plugin->getName() . '.phar/vendor/autoload.php';
        if (!is_file($bootstrap)) {
            $plugin->getLogger()->error('Could not find autoload.php in plugin phar, directory: ' . $bootstrap);
            Server::getInstance()->getPluginManager()->disablePlugin($plugin);

            return;
        }

        require_once $bootstrap;

        try {
            Curl::register($plugin);
        } catch (InvalidArgumentException $e) {
            $plugin->getLogger()->warning('libasynCurl is already loaded!');
        } catch (Exception $e) {
            $plugin->getLogger()->logException($e);
        }

        $plugin->saveDefaultConfig();

        $apiKey = $plugin->getConfig()->get('api-key');
        if (!is_string($apiKey)) {
            throw new InvalidArgumentException('Invalid API key');
        }

        $this->defaultHeaders[] = 'X-API-KEY: ' . $apiKey;

        Server::getInstance()->getPluginManager()->registerEvents(new PlayerLoginListener(), $plugin);

        $this->messageBrokerThread = MessageBrokerThread::create($plugin);
        $this->messageBrokerThread->start(Thread::INHERIT_CONSTANTS);

        $this->serverId = Server::getInstance()->getIp() . ':' . Server::getInstance()->getPort();
    }

    public function shutdown(): void {
        if (!$this->loaded) return;

        $this->loaded = false;

        $this->messageBrokerThread?->shutdown();
    }

    /**
     * @return string
     */
    public function getServerId(): string {
        if ($this->serverId === null) {
            throw new InvalidArgumentException('Server ID is null');
        }

        return $this->serverId;
    }

    /**
     * @param string $xuid
     */
    public function addFailedRequest(string $xuid): void {
        if ($this->hasFailedRequest($xuid)) return;

        $this->failedRequests[] = $xuid;
    }

    /**
     * @param string $xuid
     *
     * @return bool
     */
    public function hasFailedRequest(string $xuid): bool {
        return in_array($xuid, $this->failedRequests, true);
    }

    /**
     * @param string $xuid
     */
    public function removeFailedRequest(string $xuid): void {
        $key = array_search($xuid, $this->failedRequests, true);
        if ($key === false) return;

        unset($this->failedRequests[$key]);
    }

    /**
     * @param AbstractPacket $packet
     */
    public function registerPacket(AbstractPacket $packet): void {
        if (isset($this->packetsPool[$packet->pid()])) {
            throw new InvalidArgumentException('Packet with PID ' . $packet->pid() . ' already exists');
        }

        $this->packetsPool[$packet->pid()] = clone $packet;
    }

    /**
     * @param int $pid
     *
     * @return AbstractPacket|null
     */
    public function getPacketByPid(int $pid): ?AbstractPacket {
        if (!isset($this->packetsPool[$pid])) {
            throw new InvalidArgumentException('Packet with PID ' . $pid . ' not found');
        }

        return clone $this->packetsPool[$pid];
    }

    /**
     * @return array
     */
    public static function defaultHeaders(): array {
        return self::getInstance()->defaultHeaders;
    }

    /**
     * @param string      $xuid
     * @param PlayerState $state
     *
     * @return string
     */
    public static function createQueryByXuid(string $xuid, PlayerState $state): string {
        return self::PLAYER_QUERY_XUID . $xuid . self::PLAYER_QUERY_STATE . strtolower($state->name);
    }

    /**
     * @param string      $name
     * @param PlayerState $state
     *
     * @return string
     */
    public static function createQueryByName(string $name, PlayerState $state): string {
        return self::PLAYER_QUERY_NAME . $name . self::PLAYER_QUERY_STATE . strtolower($state->name);
    }
}