<?php

declare(strict_types=1);

namespace bitrule\gorufus;

use bitrule\gorufus\listener\PlayerJoinListener;
use bitrule\gorufus\listener\PlayerPreLoginListener;
use bitrule\gorufus\listener\PlayerQuitListener;
use bitrule\gorufus\service\PlayerService;
use bitrule\gorufus\service\protocol\PlayerJoinedNetworkPacket;
use bitrule\services\Service;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\SingletonTrait;

final class Gorufus extends PluginBase {
    use SingletonTrait;

    protected function onLoad(): void {
        $this->saveDefaultConfig();
    }

    public function onEnable(): void {
        self::setInstance($this);

        Service::getInstance()->load($this);
        Service::getInstance()->registerPacket(new PlayerJoinedNetworkPacket());

        $this->getServer()->getPluginManager()->registerEvents(new PlayerPreLoginListener(), $this);
        $this->getServer()->getPluginManager()->registerEvents(new PlayerJoinListener(), $this);
        $this->getServer()->getPluginManager()->registerEvents(new PlayerQuitListener(), $this);

        $this->getScheduler()->scheduleDelayedRepeatingTask(
            new ClosureTask(fn() => PlayerService::getInstance()->ping()),
            20,
            20 * 5
        );
    }
}