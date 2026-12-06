<?php

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_club');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error'         => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/register', name: 'app_register')]
    public function register(Request $request, EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher, Security $security): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_club');
        }

        $errors = [];
        $email = trim((string) $request->request->get('email', ''));
        $displayName = trim((string) $request->request->get('display_name', ''));

        if ($request->isMethod('POST')) {
            $password = (string) $request->request->get('password', '');

            if (!$this->isCsrfTokenValid('register', $request->request->get('_csrf_token'))) {
                $errors[] = 'Le formulaire a expiré, merci de réessayer.';
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Adresse email invalide.';
            } elseif ($entityManager->getRepository(User::class)->findOneBy(['email' => mb_strtolower($email)])) {
                $errors[] = 'Un compte existe déjà avec cette adresse email.';
            }
            if ($displayName === '' || mb_strlen($displayName) > 100) {
                $errors[] = 'Le nom doit faire entre 1 et 100 caractères.';
            }
            if (mb_strlen($password) < 8) {
                $errors[] = 'Le mot de passe doit faire au moins 8 caractères.';
            }
            if (!$request->request->getBoolean('accept_terms')) {
                $errors[] = 'Merci de confirmer avoir lu la politique de confidentialité.';
            }

            if (!$errors) {
                $user = new User();
                $user->setEmail(mb_strtolower($email));
                $user->setDisplayName($displayName);
                $user->setPassword($passwordHasher->hashPassword($user, $password));
                $user->setCreatedAt(new \DateTime());
                $entityManager->persist($user);
                $entityManager->flush();

                // Connexion directe après l'inscription
                $security->login($user, 'form_login', 'main');

                return $this->redirectToRoute('app_club');
            }
        }

        return $this->render('security/register.html.twig', [
            'errors'       => $errors,
            'email'        => $email,
            'display_name' => $displayName,
            'accept_terms' => $request->request->getBoolean('accept_terms'),
        ]);
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        // Intercepté par le pare-feu (voir security.yaml)
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}
