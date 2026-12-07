<?php

namespace App\Entity;

use App\Repository\AbsenceRepository;
use App\Validator\AbsenceOccurrence;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Absence d'un étudiant à UNE occurrence (date) d'une séance récurrente.
 */
#[ORM\Entity(repositoryClass: AbsenceRepository::class)]
#[ORM\UniqueConstraint(
    name: 'uniq_absence_etudiant_occurrence',
    columns: ['etudiant_id', 'seance_id', 'date_absence']
)]
#[UniqueEntity(
    fields: ['etudiant', 'seance', 'dateAbsence'],
    message: 'Cette absence est déjà enregistrée pour cet étudiant à cette séance.',
    errorPath: 'etudiant'
)]
#[AbsenceOccurrence]
class Absence
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: "L'étudiant est obligatoire.")]
    private ?Etudiant $etudiant = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'La séance est obligatoire.')]
    private ?Seance $seance = null;

    /** Date de l'occurrence manquée. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: "La date d'absence est obligatoire.")]
    private ?\DateTimeImmutable $dateAbsence = null;

    #[ORM\Column]
    private bool $justifiee = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtudiant(): ?Etudiant
    {
        return $this->etudiant;
    }

    public function setEtudiant(?Etudiant $etudiant): static
    {
        $this->etudiant = $etudiant;

        return $this;
    }

    public function getSeance(): ?Seance
    {
        return $this->seance;
    }

    public function setSeance(?Seance $seance): static
    {
        $this->seance = $seance;

        return $this;
    }

    public function getDateAbsence(): ?\DateTimeImmutable
    {
        return $this->dateAbsence;
    }

    public function setDateAbsence(?\DateTimeImmutable $dateAbsence): static
    {
        $this->dateAbsence = $dateAbsence;

        return $this;
    }

    public function isJustifiee(): bool
    {
        return $this->justifiee;
    }

    public function setJustifiee(bool $justifiee): static
    {
        $this->justifiee = $justifiee;

        return $this;
    }
}
