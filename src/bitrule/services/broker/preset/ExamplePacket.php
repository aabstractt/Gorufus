<?php

declare(strict_types=1);

namespace bitrule\services\broker\preset;

use bitrule\services\broker\AbstractPacket;
use pocketmine\network\mcpe\protocol\serializer\PacketSerializer;
use RuntimeException;

final class ExamplePacket extends AbstractPacket {

    /** @var string|null */
    private ?string $serverId = null;
    private ?string $playerName = null;

    public function __construct() {
        parent::__construct(0);
    }

    /**
     * @param PacketSerializer $packetSerializer
     */
    public function encode(PacketSerializer $packetSerializer): void {
        if ($this->serverId === null || $this->playerName === null) {
            throw new RuntimeException('Server ID or player name is null');
        }

        $packetSerializer->putString($this->serverId);
        $packetSerializer->putString($this->playerName);
    }

    /**
     * @param PacketSerializer $packetSerializer
     */
    public function decode(PacketSerializer $packetSerializer): void {
        $this->serverId = $packetSerializer->getString();
        $this->playerName = $packetSerializer->getString();
    }

    /**
     * Method to handle the packet
     */
    public function onHandle(): void {}

    /**
     * @param string $serverId
     * @param string $playerName
     *
     * @return self
     */
    public static function create(string $serverId, string $playerName): self {
        $packet = new ExamplePacket();

        $packet->serverId = $serverId;
        $packet->playerName = $playerName;

        return $packet;
    }
}