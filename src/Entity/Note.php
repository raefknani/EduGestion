<?php

namespace App\Entity;

use App\Repository\NoteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: NoteRepository::class)]
#[ORM\UniqueConstraint(
    name: 'uniq_note_evaluation',
    columns: ['etudiant_id', 'matiere_id', 'evaluation', 'type_evaluation', 'date_evaluation']
)]
#[UniqueEntity(
    fields: ['etudiant', 'matiere', 'evaluation', 'typeEvaluation', 'dateEvaluation'],
    message: 'Cette évaluation est déjà enregistrée pour cet étudiant et cette matière.'
)]
class Note
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: "L'étudiant est obligatoire.")]
    private ?Etudiant $etudiant = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    #[Assert\NotNull(message: 'La matière est obligatoire.')]
    private ?Matiere $matiere = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    #[Assert\NotNull(message: 'Le groupe est obligatoire.')]
    private ?Groupe $groupe = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    #[Assert\NotNull(message: 'Le professeur est obligatoire.')]
    private ?Professeur $professeur = null;

    #[ORM\Column(name: 'nom_etudiant', length: 100, nullable: true)]
    private ?string $legacyNomEtudiant = null;

    #[ORM\Column(name: 'matiere', length: 100, nullable: true)]
    private ?string $legacyMatiere = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: "L'intitulé de l'évaluation est obligatoire.")]
    private ?string $evaluation = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\NotNull(message: "Le type d'évaluation est obligatoire.")]
    #[Assert\Choice(
        choices: ['examen', 'devoir', 'controle'],
        message: "Choisissez un type d'évaluation valide."
    )]
    private ?string $typeEvaluation = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Assert\NotNull(message: "La date de l'évaluation est obligatoire.")]
    private ?\DateTimeImmutable $dateEvaluation = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'La note est obligatoire.')]
    #[Assert\Range(
        min: 0,
        max: 20,
        notInRangeMessage: 'La note doit être comprise entre {{ min }} et {{ max }}.'
    )]
    private ?float $note = null;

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
        $this->groupe = $etudiant?->getGroupe();
        if ($etudiant !== null) {
            $this->legacyNomEtudiant = null;
        }

        return $this;
    }

    public function getMatiere(): ?Matiere
    {
        return $this->matiere;
    }

    public function setMatiere(?Matiere $matiere): static
    {
        $this->matiere = $matiere;
        if ($matiere !== null) {
            $this->legacyMatiere = null;
        }

        return $this;
    }

    public function getLegacyNomEtudiant(): ?string
    {
        return $this->legacyNomEtudiant;
    }

    public function getLegacyMatiere(): ?string
    {
        return $this->legacyMatiere;
    }

    public function getGroupe(): ?Groupe
    {
        return $this->groupe;
    }

    public function setGroupe(?Groupe $groupe): static
    {
        $this->groupe = $groupe;

        return $this;
    }

    public function getProfesseur(): ?Professeur
    {
        return $this->professeur;
    }

    public function setProfesseur(?Professeur $professeur): static
    {
        $this->professeur = $professeur;

        return $this;
    }

    public function getEvaluation(): ?string
    {
        return $this->evaluation;
    }

    public function setEvaluation(string $evaluation): static
    {
        $this->evaluation = trim($evaluation);

        return $this;
    }

    public function getTypeEvaluation(): ?string
    {
        return $this->typeEvaluation;
    }

    public function setTypeEvaluation(string $typeEvaluation): static
    {
        $this->typeEvaluation = $typeEvaluation;

        return $this;
    }

    public function getDateEvaluation(): ?\DateTimeImmutable
    {
        return $this->dateEvaluation;
    }

    public function setDateEvaluation(\DateTimeImmutable $dateEvaluation): static
    {
        $this->dateEvaluation = $dateEvaluation;

        return $this;
    }

    public function getNote(): ?float
    {
        return $this->note;
    }

    public function setNote(float $note): static
    {
        $this->note = $note;

        return $this;
    }
}
