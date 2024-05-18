<?php

declare(strict_types=1);

namespace bitrule\gorufus\listener;

use bitrule\gorufus\service\PlayerService;
use bitrule\services\Service;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerQuitEvent;

final class PlayerQuitListener implements Listener {

    /**
     * @param PlayerQuitEvent $ev
     *
     * @priority NORMAL
     */
    public function onPlayerQuitEvent(PlayerQuitEvent $ev): void {
        $player = $ev->getPlayer();

        PlayerService::getInstance()->unload($player->getXuid());
        Service::getInstance()->unloadObject($player->getXuid());
    }
}