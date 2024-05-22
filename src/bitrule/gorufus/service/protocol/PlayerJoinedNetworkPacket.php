<?php

declare(strict_types=1);

namespace bitrule\gorufus\service\protocol;

use bitrule\services\broker\AbstractPacket;
use pocketmine\network\mcpe\protocol\serializer\PacketSerializer;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use RuntimeException;
use function is_string;
use function str_replace;

final class PlayerJoinedNetworkPacket extends AbstractPacket {

    /** @var string|null $displayName */
    private ?string $displayName = null;
    /**
     * The server ID of the player currently connected to
     *
     * @var string|null $serverId
     */
    private ?string $serverId = null;
    /**
     * The server ID of the player previously connected to
     * If the player has not connected to any server before, this value will be null
     *
     * @var string|null $lastServerId
     */
    private ?string $lastServerId = null;

    public function __construct() {
        parent::__construct(1);
    }

    /**
     * @param PacketSerializer $packetSerializer
     */
    public function decode(PacketSerializer $packetSerializer): void {
        $this->displayName = $packetSerializer->getString();
        $this->serverId = $packetSerializer->getString();

        if (!$packetSerializer->getBool()) return;

        $this->lastServerId = $packetSerializer->getString();
    }

    public function onHandle(): void {
        if ($this->serverId === null ) {
            throw new RuntimeException('Server ID is null');
        }

        if ($this->displayName === null) {
            throw new RuntimeException('Display name is null');
        }

        $displayName = str_replace('&', '§', $this->displayName);
        if (!is_string($displayName)) {
            throw new RuntimeException('Display name is not a string');
        }

        Server::getInstance()->broadcastMessage(TextFormat::colorize('&b[S]&r&7 ' . $displayName . '&r&7 joined &f' . $this->serverId . ($this->lastServerId !== null ? '&7 from &f' . $this->lastServerId : '')));
    }
}