<?php

namespace App\Security\Voter;

use App\Entity\Seance;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * SEANCE_APPEL : seul le professeur de la séance peut faire l'appel
 * (marquer des absences) sur ses occurrences.
 *
 * @extends Voter<string, Seance>
 */
final class SeanceVoter extends Voter
{
    public const APPEL = 'SEANCE_APPEL';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::APPEL && $subject instanceof Seance;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User || !\in_array('ROLE_PROFESSOR', $user->getRoles(), true)) {
            return false;
        }

        $proprietaire = $subject->getProfesseur()?->getUser();

        return $proprietaire !== null && $proprietaire->getId() === $user->getId();
    }
}
