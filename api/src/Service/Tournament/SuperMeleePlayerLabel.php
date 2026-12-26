<?php

declare(strict_types=1);

namespace App\Service\Tournament;

use App\Entity\Player;
use App\Entity\TournamentTeam;

final class SuperMeleePlayerLabel
{
    public function of(Player $player): string
    {
        $name = TournamentTeam::defaultPlayerLabel($player);
        if ($name !== '') {
            return $name;
        }
        $nickname = trim($player->getNickname());

        return $nickname !== '' ? $nickname : (string) $player->getId();
    }
}
