<?php

declare(strict_types=1);

namespace bitrule\gorufus\listener;

use bitrule\gorufus\Gorufus;
use bitrule\gorufus\object\PlayerInfo;
use bitrule\gorufus\object\query\PlayerState;
use bitrule\gorufus\service\PlayerService;
use bitrule\services\response\EmptyResponse;
use bitrule\services\response\PongResponse;
use bitrule\services\Service;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerPreLoginEvent;
use pocketmine\player\XboxLivePlayerInfo;
use pocketmine\utils\TextFormat;
use function date;
use function is_string;
use function round;

final class PlayerPreLoginListener implements Listener {

    /**
     * @param PlayerPreLoginEvent $ev
     *
     * @priority NORMAL
     */
    public function onPlayerPreLoginListener(PlayerPreLoginEvent $ev): void {
        $xboxLivePlayerInfo = $ev->getPlayerInfo();
        if (!$xboxLivePlayerInfo instanceof XboxLivePlayerInfo) {
            $ev->setKickFlag(PlayerPreLoginEvent::KICK_FLAG_PLUGIN, TextFormat::RED . 'You must be signed in to Xbox Live to join this server.');

            return;
        }

        if (!PlayerService::getInstance()->isRunning()) {
            $ev->setKickFlag(PlayerPreLoginEvent::KICK_FLAG_PLUGIN, TextFormat::RED . 'Our API Service is not running. Please try again later.');

            return;
        }

        $extraData = $xboxLivePlayerInfo->getExtraData();
        if (!isset($extraData['Waterdog_IP'])) {
            $ev->setKickFlag(PlayerPreLoginEvent::KICK_FLAG_PLUGIN, TextFormat::RED . 'Failed to get your IP address. Please try again later.');

            return;
        }

        if (!is_string($extraData['Waterdog_IP'])) {
            $ev->setKickFlag(PlayerPreLoginEvent::KICK_FLAG_PLUGIN, TextFormat::RED . 'Failed to get your IP address. Please try again later.');

            return;
        }

        PlayerService::getInstance()->fetch(
            Service::createQueryByXuid($xboxLivePlayerInfo->getXuid(), PlayerState::ONLINE),
            fn (PlayerInfo $playerInfo) => PlayerService::getInstance()->cache($playerInfo),
            function(EmptyResponse $response) use ($extraData, $xboxLivePlayerInfo): void {
                if ($response->getMessage() !== Service::PLAYER_NOT_FOUND_RESPONSE) {
                    Gorufus::getInstance()->getLogger()->error(TextFormat::RED . 'Failed to load player info: ' . $response->getMessage());

                    Service::getInstance()->addFailedRequest($xboxLivePlayerInfo->getXuid());

                    return;
                }

                PlayerService::getInstance()->post(
                    $playerInfo = new PlayerInfo(
                        $xboxLivePlayerInfo->getXuid(),
                        $xboxLivePlayerInfo->getUsername(),
                        date('Y-m-d H:i:s'),
                        PlayerState::ONLINE,
                        date('Y-m-d H:i:s'),
                        date('Y-m-d H:i:s'),
                        [$xboxLivePlayerInfo->getUsername()],
                        [$extraData['Waterdog_IP']]
                    ),
                    function (PongResponse $pong) use ($playerInfo): void {
                        Gorufus::getInstance()->getLogger()->info(TextFormat::GREEN . 'Player info posted in our API Service (' . round($pong->getResponseTimestamp() - $pong->getInitialTimestamp(), 2) . 'ms)');

                        PlayerService::getInstance()->cache($playerInfo);
                    },
                    function (EmptyResponse $response) use ($xboxLivePlayerInfo): void {
                        Gorufus::getInstance()->getLogger()->error(TextFormat::RED . 'Failed to post player info: ' . $response->getMessage());

                        Service::getInstance()->addFailedRequest($xboxLivePlayerInfo->getXuid());
                    }
                );
            }
        );
    }
}