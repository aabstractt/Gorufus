<?php

declare(strict_types=1);

namespace bitrule\gorufus\service;

use bitrule\gorufus\Gorufus;
use bitrule\gorufus\object\PlayerInfo;
use bitrule\services\response\EmptyResponse;
use bitrule\services\response\PongResponse;
use bitrule\services\Service;
use Closure;
use libasynCurl\Curl;
use pocketmine\player\Player;
use pocketmine\utils\InternetRequestResult;
use pocketmine\utils\SingletonTrait;
use function is_array;
use function json_decode;
use function microtime;
use function strtolower;

final class PlayerService {
    use SingletonTrait {
        setInstance as private;
        reset as private;
    }

    /**
     * Let know if the service is running
     * This is updated when we receive the Pong response every 5 seconds!
     *
     * @var bool $running
     */
    private bool $running = false;
    /** @var array<string, PlayerInfo> */
    private array $playerInfo = [];
    /** @var array<string, Player> */
    private array $playersObject = [];

    /**
     * @return bool
     */
    public function isRunning(): bool {
        return $this->running;
    }

    /**
     * @param PlayerInfo $playerInfo
     */
    public function cache(PlayerInfo $playerInfo): void {
        $this->playerInfo[$playerInfo->getXuid()] = $playerInfo;
    }

    /**
     * @param string $xuid
     *
     * @return PlayerInfo|null
     */
    public function getPlayerInfo(string $xuid): ?PlayerInfo {
        return $this->playerInfo[$xuid] ?? null;
    }

    /**
     * @param string $xuid
     */
    public function unload(string $xuid): void {
        unset($this->playerInfo[$xuid], $this->playersObject[$xuid]);
    }

    /**
     * @param Player $player
     */
    public function cacheObject(Player $player): void {
        $this->playersObject[$player->getXuid()] = $player;
    }

    /**
     * Sent a ping request to the service
     * If we receive any exception, we will consider the service as not running
     * If we receive a pong response, we will consider the service as running
     */
    public function ping(): void {
        Curl::getRequest(
            Service::URL . '/ping',
            10,
            Service::defaultHeaders(),
            function (?InternetRequestResult $result): void {
                $oldRunning = $this->running;

                $this->running = $result !== null && $result->getCode() === Service::CODE_OK;

                if ($oldRunning && !$this->running) {
                    Gorufus::getInstance()->getLogger()->warning('Our Service is now shutdown!');

                    return;
                }

                if (!$oldRunning && $this->running) {
                    Gorufus::getInstance()->getLogger()->info('Our Service is now running!');
                }
            }
        );
    }

    /**
     * @param string                       $query
     * @param Closure(PlayerInfo): void    $onCompletion
     * @param Closure(EmptyResponse): void $onFail
     */
    public function fetch(string $query, Closure $onCompletion, Closure $onFail): void {
        Curl::getRequest(
            Service::URL . '/player' . $query,
            10,
            Service::defaultHeaders(),
            function (?InternetRequestResult $result) use ($onCompletion, $onFail): void {
                if ($result === null) {
                    $onFail(EmptyResponse::create(Service::CODE_BAD_REQUEST_GATEWAY, 'No body'));

                    return;
                }

                $body = json_decode($result->getBody(), true);
                if (!is_array($body)) {
                    $onFail(EmptyResponse::create(Service::CODE_INTERNAL_SERVER_ERROR, 'No valid body response'));

                    return;
                }

                $code = $result->getCode();
                if ($code === Service::CODE_OK) {
                    try {
                        $onCompletion(PlayerInfo::fromArray($body));
                    } catch (\Exception $ignored) {
                        $onFail(EmptyResponse::create(Service::CODE_INTERNAL_SERVER_ERROR, 'Failed to parse player'));

                        Gorufus::getInstance()->getLogger()->error('Failed to parse player: ' . $ignored->getMessage());
                    }

                    return;
                }

                if (!isset($body['message'])) {
                    $onFail(EmptyResponse::create(Service::CODE_INTERNAL_SERVER_ERROR, 'No valid body message'));

                    return;
                }

                if ($code === Service::CODE_NOT_FOUND) {
                    $onFail(EmptyResponse::create(Service::CODE_NOT_FOUND, Service::PLAYER_NOT_FOUND_RESPONSE));

                    return;
                }

                $onFail(EmptyResponse::create($code, $body['message']));
            }
        );
    }

    /**
     * Sent a post request to our API Service
     * This is used to update the player information
     * If the player is not found, we will return a 404 response
     *
     * @param PlayerInfo                   $playerInfo
     * @param Closure(PongResponse): void  $onCompletion
     * @param Closure(EmptyResponse): void $onFail
     */
    public function post(PlayerInfo $playerInfo, Closure $onCompletion, Closure $onFail): void {
        $initialTimestamp = microtime(true);

        $args = [
        	'xuid' => $playerInfo->getXuid(),
        	'name' => $playerInfo->getName(),
        	'state' => strtolower($playerInfo->getState()->name),
        	'first_join_date' => $playerInfo->getFirstJoinDate(),
        	'last_join_date' => $playerInfo->getLastJoinDate(),
        	'last_logout_date' => $playerInfo->getLastLogoutDate(),
        	'known_aliases' => $playerInfo->getKnownAliases(),
        	'known_addresses' => $playerInfo->getKnownAddresses()
        ];

        Curl::postRequest(
            Service::URL . '/player' . Service::createQueryByXuid($playerInfo->getXuid(), $playerInfo->getState()),
            $args,
            10,
            Service::defaultHeaders(),
            function (?InternetRequestResult $result) use ($initialTimestamp, $onCompletion, $onFail): void {
                if ($result === null) {
                    $onFail(EmptyResponse::create(Service::CODE_BAD_REQUEST_GATEWAY, 'No body'));

                    return;
                }

                $body = json_decode($result->getBody(), true);
                if (!is_array($body)) {
                    $onFail(EmptyResponse::create(Service::CODE_INTERNAL_SERVER_ERROR, 'No valid body response after post'));

                    return;
                }

                $code = $result->getCode();
                if ($code === Service::CODE_OK) {
                    $onCompletion(new PongResponse(
                        $code,
                        $initialTimestamp,
                        microtime(true)
                    ));

                    return;
                }

                if (!isset($body['message'])) {
                    $onFail(EmptyResponse::create(Service::CODE_INTERNAL_SERVER_ERROR, 'No body after post'));

                    return;
                }

                if ($code === Service::CODE_NOT_FOUND) {
                    $onFail(EmptyResponse::create(Service::CODE_NOT_FOUND, 'Route not found'));

                    return;
                }

                $onFail(EmptyResponse::create($code, $body['message']));
            }
        );
    }

    /**
     * @param string $xuid
     */
    public function postJoined(string $xuid): void {
        Curl::postRequest(
            Service::URL . '/player/joined?xuid=' . $xuid . '&server_id=' . Service::getInstance()->getServerId(),
            [],
            10,
            Service::defaultHeaders(),
            function (?InternetRequestResult $result): void {
                if ($result === null) {
                    Gorufus::getInstance()->getLogger()->warning('Failed to post joined');

                    return;
                }

                $body = json_decode($result->getBody(), true);
                if (!is_array($body) || !isset($body['message'])) {
                    Gorufus::getInstance()->getLogger()->warning('Failed to post joined: No body');

                    return;
                }

                $code = $result->getCode();
                if ($code !== Service::CODE_OK) {
                    Gorufus::getInstance()->getLogger()->warning('Failed to post joined: ' . $body['message']);
                } else {
                    Gorufus::getInstance()->getLogger()->info('Successfully posted joined');
                }
            }
        );
    }
}