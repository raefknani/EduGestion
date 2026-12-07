<?php

namespace App\Entity;

use App\Repository\AnnulationSeanceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: AnnulationSeanceRepository::class)]
#[ORM\UniqueConstraint(
    name: 'uniq_annulation_seance_date',
    columns: ['seance_id', 'date_annulation']
)]
#[UniqueEntity(
    fields: ['seance', 'dateAnnulation'],
    message: 'Cette séance est déjà annulée à cette date.'
)]
class AnnulationSeance
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Seance::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Seance $seance = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $dateAnnulation = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $motif = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getDateAnnulation(): ?\DateTimeImmutable
    {
        return $this->dateAnnulation;
    }

    public function setDateAnnulation(
        \DateTimeImmutable $dateAnnulation
    ): static {
        $this->dateAnnulation = $dateAnnulation;

        return $this;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function setMotif(?string $motif): static
    {
        $this->motif = $motif;

        return $this;
    }

    /**
     * La date annulée doit être une vraie occurrence de la séance :
     * bon jour de la semaine et comprise dans la période de récurrence.
     */
    #[Assert\Callback]
    public function validerOccurrence(ExecutionContextInterface $context): void
    {
        if ($this->seance === null || $this->dateAnnulation === null) {
            return;
        }

        $jours = [
            1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi',
            4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi',
            7 => 'Dimanche',
        ];

        $date = $this->dateAnnulation->format('Y-m-d');
        $jour = $jours[(int) $this->dateAnnulation->format('N')];

        if ($jour !== $this->seance->getJourSemaine()) {
            $context->buildViolation(sprintf(
                'Cette séance a lieu le %s, pas le %s.',
                $this->seance->getJourSemaine(),
                $jour
            ))->atPath('dateAnnulation')->addViolation();

            return;
        }

        $debut = $this->seance->getDateDebut()?->format('Y-m-d');
        $fin = $this->seance->getDateFin()?->format('Y-m-d');

        if (($debut !== null && $date < $debut) || ($fin !== null && $date > $fin)) {
            $context->buildViolation(
                'La date est en dehors de la période de la séance.'
            )->atPath('dateAnnulation')->addViolation();
        }
    }
}