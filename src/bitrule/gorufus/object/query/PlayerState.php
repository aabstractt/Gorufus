<?php

declare(strict_types=1);

namespace bitrule\gorufus\object\query;

use InvalidArgumentException;
use function strtoupper;

enum PlayerState {

    case ONLINE;
    case OFFLINE;

    /**
     * @param string $name
     *
     * @return PlayerState
     */
    public static function valueOf(string $name): PlayerState {
        return match (strtoupper($name)) {
            'ONLINE' => PlayerState::ONLINE,
            'OFFLINE' => PlayerState::OFFLINE,
            default => throw new InvalidArgumentException("Invalid PlayerState name: $name"),
        };
    }
}