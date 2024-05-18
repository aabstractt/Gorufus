<?php

declare(strict_types=1);

namespace bitrule\services\broker;

use pocketmine\network\mcpe\protocol\serializer\PacketSerializer;

abstract class AbstractPacket {

    /**
     * @param int $pid
     */
    public function __construct(
        private readonly int $pid
    ) {}

    /**
     * @return int
     */
    public function pid(): int {
        return $this->pid;
    }

    /**
     * @param PacketSerializer $packetSerializer
     */
    abstract public function encode(PacketSerializer $packetSerializer): void;

    /**
     * @param PacketSerializer $packetSerializer
     */
    abstract public function decode(PacketSerializer $packetSerializer): void;

    /**
     * Method to handle the packet
     */
    public function onHandle(): void {}
}