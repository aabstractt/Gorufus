<?php

declare(strict_types=1);

namespace bitrule\gorufus;

use bitrule\gorufus\listener\PlayerJoinListener;
use bitrule\gorufus\listener\PlayerPreLoginListener;
use bitrule\gorufus\listener\PlayerQuitListener;
use bitrule\gorufus\service\protocol\PlayerDisconnectedNetworkPacket;
use bitrule\gorufus\service\protocol\PlayerJoinedNetworkPacket;
use bitrule\hyrium\parties\adapter\HyriumPartyAdapter;
use bitrule\parties\PartiesPlugin;
use bitrule\services\Service;
use DateInterval;
use DateTime;
use Exception;
use pocketmine\plugin\PluginBase;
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
        Service::getInstance()->registerPacket(new PlayerDisconnectedNetworkPacket());

        $this->getServer()->getPluginManager()->registerEvents(new PlayerPreLoginListener(), $this);
        $this->getServer()->getPluginManager()->registerEvents(new PlayerJoinListener(), $this);
        $this->getServer()->getPluginManager()->registerEvents(new PlayerQuitListener(), $this);

        // Register the HyriumPartyAdapter
        PartiesPlugin::getInstance()->setPartyAdapter(HyriumPartyAdapter::create($this));
    }

    /**
     * @return string
     */
    public static function now(): string {
        return date('d-m-Y H:i:s');
    }

    /**
     * Parses the input string to a string date
     *
     * @param string $input
     *
     * @return string|null
     */
    public static function parseFromInput(string $input): ?string {
        $split = str_split($input);
        $numbers = '';

        $now = new DateTime('NOW');
        $changes = false;

        foreach ($split as $char) {
            if (is_numeric($char)) {
                $numbers .= $char;

                continue;
            }

            if (!is_numeric($numbers)) continue;

            try {
                $now->add(self::convertInputToValue((int) $numbers, $char));

                $changes = true;
            } catch (Exception $e) {
                self::getInstance()->getLogger()->logException($e);
            }
        }

        return $changes ? $now->format('d-m-Y H:i:s') : null;
    }

    /**
     * @param int    $value
     * @param string $unit
     *
     * @return DateInterval
     * @throws Exception
     */
    private static function convertInputToValue(int $value, string $unit): DateInterval {
        $dateInterval = match ($unit) {
            'M' => DateInterval::createFromDateString($value . ' months'),
            'h' => DateInterval::createFromDateString($value . ' hours'),
            'd' => DateInterval::createFromDateString($value . ' days'),
            'w' => self::convertInputToValue($value * 7, 'd'),
            'm' => DateInterval::createFromDateString($value . ' minutes'),
            'y' => DateInterval::createFromDateString($value . ' years'),
            default => throw new Exception('Invalid unit')
        };

        if (is_bool($dateInterval)) {
            throw new Exception('Invalid unit');
        }

        return $dateInterval;
    }
}