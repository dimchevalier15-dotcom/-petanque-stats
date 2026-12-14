<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Entity\Player;

final class SuperMeleePlayerLabel
{
    public function of(Player $player): string
    {
        $nickname = trim($player->getNickname());
        if ($nickname !== '') {
            return $nickname;
        }
        $name = trim($player->getFirstName().' '.$player->getLastName());
        if ($name !== '') {
            return $name;
        }

        return (string) $player->getId();
    }
}
