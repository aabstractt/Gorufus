<?php

declare(strict_types=1);

namespace bitrule\services\listener;

use bitrule\services\Service;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerLoginEvent;
use pocketmine\utils\TextFormat;

final class PlayerLoginListener implements Listener {

    /**
     * @param PlayerLoginEvent $ev
     *
     * @priority NORMAL
     */
    public function onPlayerLoginEvent(PlayerLoginEvent $ev): void {
        $player = $ev->getPlayer();
        if (!Service::getInstance()->hasFailedRequest($player->getXuid())) return;

        $ev->setKickMessage(TextFormat::RED . 'Our services are currently unavailable, please try again later');
        $ev->cancel();

        Service::getInstance()->removeFailedRequest($player->getXuid());
    }
}