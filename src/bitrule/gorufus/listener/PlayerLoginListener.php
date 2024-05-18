<?php

declare(strict_types=1);

namespace bitrule\gorufus\listener;

use bitrule\gorufus\service\PlayerService;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\utils\TextFormat;
use RuntimeException;

final class PlayerLoginListener implements Listener {

    /**
     * @param PlayerLoginEvent $ev
     *
     * @priority MONITOR
     */
    public function onPlayerLoginEvent(PlayerJoinEvent $ev): void {
        $player = $ev->getPlayer();
        if (!$player->isOnline()) {
            throw new RuntimeException('Player is not online');
        }

        $playerInfo = PlayerService::getInstance()->getPlayerInfo($player->getXuid());
        if ($playerInfo === null) {
            throw new RuntimeException('PlayerInfo is null');
        }

        PlayerService::getInstance()->postJoined($playerInfo->getXuid());
    }
}