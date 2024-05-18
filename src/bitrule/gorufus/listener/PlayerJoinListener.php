<?php

declare(strict_types=1);

namespace bitrule\gorufus\listener;

use bitrule\gorufus\service\PlayerService;
use bitrule\services\Service;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use RuntimeException;

final class PlayerJoinListener implements Listener {

    /**
     * @param PlayerJoinEvent $ev
     *
     * @priority MONITOR
     */
    public function onPlayerLoginEvent(PlayerJoinEvent $ev): void {
        $player = $ev->getPlayer();
        if (!$player->isOnline()) {
            throw new RuntimeException('Player is not online');
        }

        if (!Service::getInstance()->isRunning()) {
            throw new RuntimeException('PlayerService is not running');
        }

        $playerInfo = PlayerService::getInstance()->getPlayerInfo($player->getXuid());
        if ($playerInfo === null) {
            throw new RuntimeException('PlayerInfo is null');
        }

        PlayerService::getInstance()->postJoined($playerInfo->getXuid());
        PlayerService::getInstance()->cacheObject($player);
    }
}