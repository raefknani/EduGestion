<?php

namespace App\Form;

use App\Entity\AnnulationSeance;
use App\Entity\Seance;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class AnnulationSeanceType extends AbstractType
{
    public function buildForm(
        FormBuilderInterface $builder,
        array $options
    ): void {
        $builder
            ->add('seance', EntityType::class, [
                'class' => Seance::class,
                'label' => 'Séance concernée',
                'placeholder' => 'Sélectionner une séance',
                'choice_label' => static function (
                    Seance $seance
                ): string {
                    return sprintf(
                        'Séance n°%s - %s',
                        $seance->getId(),
                        $seance->getMatiere()?->getNom()
                            ?? 'Matière non renseignée'
                    );
                },
                'attr' => [
                    'class' => 'form-select',
                ],
            ])

            ->add('dateAnnulation', DateType::class, [
                'label' => "Date de l'annulation",
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [
                    new Assert\NotBlank(),
                ],
                'attr' => [
                    'class' => 'form-control',
                ],
            ])

            ->add('motif', TextareaType::class, [
                'label' => "Motif de l'annulation",
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 3,
                    'maxlength' => 255,
                    'placeholder' =>
                        'Exemple : professeur absent',
                ],
            ]);
    }

    public function configureOptions(
        OptionsResolver $resolver
    ): void {
        $resolver->setDefaults([
            'data_class' => AnnulationSeance::class,
        ]);
    }
}