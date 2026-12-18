<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationFormType;
use App\Repository\UserRepository;
use App\Security\LoginFormAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Authentication\UserAuthenticatorInterface;

class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'register')]
    public function register(
        Request $request,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $em,
        VerifyEmailHelperInterface $verifyEmailHelper,
        MailerInterface $mailer,
        LoggerInterface $logger
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('home');
        }

        $user = new User();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, $form->get('plainPassword')->getData()));
            $user->setRoles(['ROLE_USER']);
            $user->setIsVerified(false);
            $em->persist($user);
            $em->flush();

            // Lien signé : l'id est passé en paramètre car l'utilisateur n'est pas encore connecté.
            $signature = $verifyEmailHelper->generateSignature(
                'verify_email',
                (string) $user->getId(),
                $user->getEmail(),
                ['id' => $user->getId()]
            );

            $email = (new TemplatedEmail())
                ->from(new Address('stubborn@blabla.com', 'Stubborn'))
                ->to($user->getEmail())
                ->subject('Stubborn : confirmez votre inscription')
                ->htmlTemplate('registration/confirmation_email.html.twig')
                ->context(['signedUrl' => $signature->getSignedUrl(), 'user' => $user]);

            try {
                $mailer->send($email);
                $this->addFlash('success', 'Compte créé ! Un e-mail de confirmation vient de vous être envoyé.');
            } catch (TransportExceptionInterface $e) {
                $logger->error('Envoi du mail de confirmation impossible : '.$e->getMessage());
                $this->addFlash('warning', "Compte créé, mais l'e-mail n'a pas pu être envoyé (serveur de mail indisponible).");
            }

            // En mode dev uniquement : lien affiché pour pouvoir faire la démo sans boîte mail.
            if ($this->getParameter('kernel.debug')) {
                $this->addFlash('info', 'Mode développement - lien de confirmation : '.$signature->getSignedUrl());
            }

            return $this->redirectToRoute('login');
        }

        return $this->render('registration/register.html.twig', ['registrationForm' => $form->createView()]);
    }

    /** Lien reçu par e-mail : active le compte puis connecte l'utilisateur et le redirige vers l'accueil. */
    #[Route('/verify/email', name: 'verify_email')]
    public function verifyUserEmail(
        Request $request,
        VerifyEmailHelperInterface $verifyEmailHelper,
        UserRepository $users,
        EntityManagerInterface $em,
        UserAuthenticatorInterface $userAuthenticator,
        LoginFormAuthenticator $authenticator
    ): Response {
        $id = $request->query->get('id');
        $user = $id ? $users->find($id) : null;
        if (null === $user) {
            throw $this->createNotFoundException();
        }

        try {
            $verifyEmailHelper->validateEmailConfirmation(
                $request->getUri(),
                (string) $user->getId(),
                $user->getEmail()
            );
        } catch (VerifyEmailExceptionInterface $e) {
            $this->addFlash('error', 'Lien de confirmation invalide ou expiré. Inscrivez-vous à nouveau.');

            return $this->redirectToRoute('register');
        }

        $user->setIsVerified(true);
        $em->flush();
        $this->addFlash('success', 'Votre compte est activé. Bienvenue chez Stubborn !');

        // Connexion automatique, puis redirection vers l'accueil (voir LoginFormAuthenticator).
        return $userAuthenticator->authenticateUser($user, $authenticator, $request)
            ?? $this->redirectToRoute('home');
    }
}
