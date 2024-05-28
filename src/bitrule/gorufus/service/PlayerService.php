<?php

declare(strict_types=1);

namespace bitrule\gorufus\service;

use bitrule\gorufus\Gorufus;
use bitrule\gorufus\object\PlayerInfo;
use bitrule\gorufus\object\query\PlayerState;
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

    /** @var array<string, PlayerInfo> */
    private array $playerInfo = [];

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
        unset($this->playerInfo[$xuid]);

        Curl::deleteRequest(
            Service::URL . '/player/' . $xuid . '/disconnect',
            [
                'xuid' => $xuid,
                'timestamp' => Gorufus::now(),
            ],
            10,
            Service::defaultHeaders(),
            function (?InternetRequestResult $result): void {
                if ($result === null) {
                    Gorufus::getInstance()->getLogger()->warning('Failed to post disconnect');

                    return;
                }

                $body = json_decode($result->getBody(), true);
                if (!is_array($body) || !isset($body['message'])) {
                    Gorufus::getInstance()->getLogger()->warning('Failed to post disconnect: No body');

                    return;
                }

                $code = $result->getCode();
                if ($code !== Service::CODE_OK) {
                    Gorufus::getInstance()->getLogger()->warning('Failed to post disconnect: ' . $body['message']);
                } else {
                    Gorufus::getInstance()->getLogger()->info('Successfully posted disconnect');
                }
            }
        );
    }

    /**
     * @param string                       $xuid
     * @param PlayerState                  $state
     * @param Closure(PlayerInfo): void    $onCompletion
     * @param Closure(EmptyResponse): void $onFail
     */
    public function lookup(string $xuid, PlayerState $state, Closure $onCompletion, Closure $onFail): void {
        Curl::getRequest(
            Service::URL . '/player/' . $xuid . '/lookup/xuid?state=' . $state->name,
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
                } elseif (!isset($body['message'])) {
                    $onFail(EmptyResponse::create(Service::CODE_INTERNAL_SERVER_ERROR, 'No valid body message'));
                } elseif ($code === Service::CODE_NOT_FOUND) {
                    $onFail(EmptyResponse::create(Service::CODE_NOT_FOUND, Service::PLAYER_NOT_FOUND_RESPONSE));
                } else {
                    $onFail(EmptyResponse::create($code, $body['message']));
                }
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
            Service::URL . '/player/' . $playerInfo->getXuid() . '/save/' . $playerInfo->getState()->name,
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
                } elseif (!isset($body['message'])) {
                    $onFail(EmptyResponse::create(Service::CODE_INTERNAL_SERVER_ERROR, 'No body after post'));
                } elseif ($code === Service::CODE_NOT_FOUND) {
                    $onFail(EmptyResponse::create(Service::CODE_NOT_FOUND, 'Route not found'));
                } else {
                    $onFail(EmptyResponse::create($code, $body['message']));
                }
            }
        );
    }

    /**
     * @param string $xuid
     */
    public function postJoined(string $xuid): void {
        Curl::postRequest(
            Service::URL . '/player/' . $xuid . '/join/' . Service::getInstance()->getServerId(),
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