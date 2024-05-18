<?php

declare(strict_types=1);

namespace bitrule\gorufus\listener;

use bitrule\gorufus\service\PlayerService;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerQuitEvent;

final class PlayerQuitListener implements Listener {

    /**
     * @param PlayerQuitEvent $ev
     *
     * @priority NORMAL
     */
    public function onPlayerQuitEvent(PlayerQuitEvent $ev): void {
        PlayerService::getInstance()->unload($ev->getPlayer()->getXuid());
    }
}