<?php

namespace App\Controller;

use App\Entity\Game;
use App\Entity\Manche;
use App\Entity\Player;
use App\Entity\Team;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/**
 * Outils communs aux routes d'un match : chargement du match et vérification que chaque
 * équipe, set ou joueur reçu appartient bien à CE match (sinon 404), pour qu'un match
 * ne puisse jamais servir à modifier les données d'un autre.
 * L'accès au match lui-même (club, compte joueur) est contrôlé par GameAccessSubscriber.
 */
abstract class AbstractGameController extends AbstractController
{
    public function __construct(protected EntityManagerInterface $entityManager)
    {
    }

    // Match désigné par son identifiant public (jamais par son identifiant numérique interne)
    protected function findGame(string $publicId): Game
    {
        return $this->entityManager->getRepository(Game::class)->findOneBy(['publicId' => $publicId])
            ?? throw $this->createNotFoundException('Match introuvable');
    }

    /**
     * Corps JSON de la requête. Le type « application/json » est exigé : un formulaire d'un autre
     * site ne peut pas l'envoyer sans autorisation CORS, ce qui protège ces routes du CSRF.
     *
     * @return array<string, mixed>
     */
    protected function jsonBody(Request $request): array
    {
        if ($request->getContentTypeFormat() !== 'json') {
            throw new UnsupportedMediaTypeHttpException('Requête JSON attendue');
        }
        $content = $request->getContent();
        if ($content === '') {
            return [];
        }
        $data = json_decode($content, true);
        if (!is_array($data)) {
            throw new BadRequestHttpException('JSON invalide');
        }

        return $data;
    }

    protected function requireTeam(Game $game, mixed $id): Team
    {
        $team = $this->findById(Team::class, $id);

        return $game->hasTeam($team) ? $team : throw $this->createNotFoundException('Équipe introuvable dans ce match');
    }

    protected function requireManche(Game $game, mixed $id): Manche
    {
        $manche = $this->findById(Manche::class, $id);

        return $game->hasManche($manche) ? $manche : throw $this->createNotFoundException('Set introuvable dans ce match');
    }

    // Joueur de ce match (et de l'équipe donnée) ; null si aucun identifiant n'est fourni
    protected function optionalPlayer(Game $game, mixed $id, ?Team $team = null): ?Player
    {
        if ($id === null || $id === '') {
            return null;
        }
        $player = $this->findById(Player::class, $id);

        return $game->findGamePlayer($player, $team) ? $player : throw $this->createNotFoundException('Joueur introuvable dans ce match');
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T|null
     */
    private function findById(string $class, mixed $id): ?object
    {
        return is_int($id) || (is_string($id) && ctype_digit($id)) ? $this->entityManager->getRepository($class)->find((int) $id) : null;
    }
}
