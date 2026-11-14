<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-admin',
    description: 'Créer un compte administrateur'
)]
class CreateAdminCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private UserRepository $userRepository
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);

        $io->title('Création d’un administrateur');

        $email = $io->ask(
            'Adresse email',
            'admin@edugestion.tn'
        );

        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error('Adresse email invalide.');
            return Command::FAILURE;
        }

        if ($this->userRepository->findOneBy(['email' => $email])) {
            $io->error('Cet email existe déjà.');
            return Command::FAILURE;
        }

        $password = $io->askHidden('Mot de passe');

        if (!$password || strlen($password) < 12) {
            $io->error(
                'Le mot de passe doit contenir au moins 12 caractères.'
            );
            return Command::FAILURE;
        }

        $confirmation = $io->askHidden(
            'Confirmer le mot de passe'
        );

        if ($password !== $confirmation) {
            $io->error('Les mots de passe ne correspondent pas.');
            return Command::FAILURE;
        }

        $user = new User();

        $user->setEmail($email);
        $user->setRoles(['ROLE_ADMIN']);

        $hashedPassword = $this->passwordHasher->hashPassword(
            $user,
            $password
        );

        $user->setPassword($hashedPassword);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success('Compte administrateur créé avec succès !');

        return Command::SUCCESS;
    }
}