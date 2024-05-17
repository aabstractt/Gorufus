<?php

declare(strict_types=1);

namespace bitrule\gorufus\object;

use bitrule\gorufus\object\query\PlayerState;
use InvalidArgumentException;
use function in_array;
use function is_string;

final class PlayerInfo {

    /**
     * @param string      $xuid
     * @param string      $name
     * @param string      $firstJoinDate
     * @param PlayerState $state
     * @param string      $lastJoinDate
     * @param string      $lastLogoutDate
     * @param string[]    $knownAliases
     * @param string[]    $knownAddresses
     */
    public function __construct(
        private readonly string $xuid,
        private readonly string $name,
        private readonly string $firstJoinDate,
        private readonly PlayerState $state,
        private string $lastJoinDate,
        private string $lastLogoutDate,
        private array $knownAliases = [],
        private array $knownAddresses = []
    ) {}

    /**
     * @return string
     */
    public function getXuid(): string {
        return $this->xuid;
    }

    /**
     * @return string
     */
    public function getName(): string {
        return $this->name;
    }

    /**
     * @return string
     */
    public function getFirstJoinDate(): string {
        return $this->firstJoinDate;
    }

    /**
     * @return PlayerState
     */
    public function getState(): PlayerState {
        return $this->state;
    }

    /**
     * @return string
     */
    public function getLastJoinDate(): string {
        return $this->lastJoinDate;
    }

    /**
     * @param string $lastJoinDate
     */
    public function setLastJoinDate(string $lastJoinDate): void {
        $this->lastJoinDate = $lastJoinDate;
    }

    /**
     * @return string
     */
    public function getLastLogoutDate(): string {
        return $this->lastLogoutDate;
    }

    /**
     * @param string $lastLogoutDate
     */
    public function setLastLogoutDate(string $lastLogoutDate): void {
        $this->lastLogoutDate = $lastLogoutDate;
    }

    /**
     * Return the known aliases of the player.
     * This is an array of XUIDs and we this information is filtered by our API Gorufus.
     *
     * @return string[]
     */
    public function getKnownAliases(): array {
        return $this->knownAliases;
    }

    /**
     * @param string $knownXuid
     */
    public function addKnownAlias(string $knownXuid): void {
        $this->knownAliases[] = $knownXuid;
    }

    /**
     * @return array
     */
    public function getKnownAddresses(): array {
        return $this->knownAddresses;
    }

    /**
     * Register a new address that the player has been seen from.
     *
     * @param string $address
     */
    public function addKnownAddress(string $address): void {
        $this->knownAddresses[] = $address;
    }

    /**
     * @param string $address
     *
     * @return bool
     */
    public function hasKnownAddress(string $address): bool {
        return in_array($address, $this->knownAddresses, true);
    }

    /**
     * @param array $body
     *
     * @return self
     */
    public static function fromArray(array $body): self {
        if (!isset($body['xuid'], $body['name'], $body['first_join_date'], $body['state'], $body['last_join_date'], $body['last_logout_date'])) {
            throw new InvalidArgumentException('Invalid player info array');
        }

        if (!is_string($body['state'])) {
            throw new InvalidArgumentException('Invalid player state');
        }

        $state = PlayerState::cases()[$body['state']] ?? null;
        if ($state === null) {
            throw new InvalidArgumentException('State ' . $body['state'] . ' is not a valid player state');
        }

        return new self(
            $body['xuid'],
            $body['name'],
            $body['first_join_date'],
            $state,
            $body['last_join_date'],
            $body['last_logout_date'],
            $body['known_aliases'] ?? [],
            $body['known_addresses'] ?? []
        );
    }
}