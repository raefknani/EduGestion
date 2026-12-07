<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * L'absence doit porter sur une occurrence réelle, passée et non annulée
 * de la séance, pour un étudiant du groupe de cette séance.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class AbsenceOccurrence extends Constraint
{
    public string $messageGroupe = "L'étudiant {{ etudiant }} n'appartient pas au groupe {{ groupe }} de cette séance.";

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
