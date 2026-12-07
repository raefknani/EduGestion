<?php

namespace App\Validator;

use App\Entity\Absence;
use App\Service\OccurrenceVerifier;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

class AbsenceOccurrenceValidator extends ConstraintValidator
{
    public function __construct(
        private OccurrenceVerifier $occurrenceVerifier,
    ) {
    }

    public function validate(mixed $absence, Constraint $constraint): void
    {
        if (!$constraint instanceof AbsenceOccurrence) {
            throw new UnexpectedTypeException($constraint, AbsenceOccurrence::class);
        }

        if (!$absence instanceof Absence) {
            return;
        }

        $seance = $absence->getSeance();
        $etudiant = $absence->getEtudiant();
        $date = $absence->getDateAbsence();

        // Champs manquants : déjà signalés par NotNull.
        if ($seance === null || $etudiant === null || $date === null) {
            return;
        }

        if ($etudiant->getGroupe() === null || $etudiant->getGroupe()->getId() !== $seance->getGroupe()?->getId()) {
            $this->context->buildViolation($constraint->messageGroupe)
                ->setParameter('{{ etudiant }}', $etudiant->getPrenom() . ' ' . $etudiant->getNom())
                ->setParameter('{{ groupe }}', (string) $seance->getGroupe()?->getNom())
                ->atPath('etudiant')
                ->addViolation();
        }

        $erreur = $this->occurrenceVerifier->erreur($seance, $date);

        if ($erreur !== null) {
            $this->context->buildViolation($erreur)
                ->atPath('dateAbsence')
                ->addViolation();
        }
    }
}
