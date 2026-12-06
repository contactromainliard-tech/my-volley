<?php

namespace App\Controller;

use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// Feuille de match PDF, avec ou sans les fautes nominatives
final class PdfController extends AbstractGameController
{
    #[Route('/game/{publicId}/pdf', name: 'app_game_pdf', methods: ['GET'])]
    public function generate(string $publicId, Request $request): Response
    {
        $spoil = $request->query->getBoolean('spoil', true);
        $game = $this->findGame($publicId);
        $team1 = $game->getTeam1();
        $team2 = $game->getTeam2();
        if (!$team1 || !$team2) {
            throw $this->createNotFoundException('Match incomplet');
        }

        // Points non annulés, par set et au total (relations déjà chargées : pas de requête par set)
        $pointsByManche = [];
        $points = [];
        foreach ($game->getManches() as $manche) {
            $pointsByManche[$manche->getId()] = $manche->getActivePoints()->getValues();
            array_push($points, ...$pointsByManche[$manche->getId()]);
        }

        // Identifiants des joueurs de chaque équipe
        $playerIds = [$team1->getId() => [], $team2->getId() => []];
        foreach ($game->getGamePlayers() as $gamePlayer) {
            $playerIds[$gamePlayer->getTeam()->getId()][] = $gamePlayer->getPlayer()->getId();
        }

        $html = $this->renderView($spoil ? 'pdf/match.html.twig' : 'pdf/match_no_spoil.html.twig', [
            // Chemin des polices embarquées (Barlow Condensed), lu par les @font-face du PDF
            'fontDir'        => $this->fontDir(),
            'game'           => $game,
            'teams'          => [$team1, $team2],
            'manches'        => $game->getManches()->getValues(),
            'players'        => $game->getGamePlayers()->getValues(),
            'points'         => $points,
            'pointsByManche' => $pointsByManche,
            'team1PlayerIds' => $playerIds[$team1->getId()],
            'team2PlayerIds' => $playerIds[$team2->getId()],
        ]);

        $dompdf = new Dompdf($this->dompdfOptions());
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $filename = ($spoil ? 'feuille-match-' : 'feuille-match-sans-fautes-') . $game->getId() . '.pdf';

        return new Response($dompdf->output(), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    private function fontDir(): string
    {
        return str_replace('\\', '/', $this->getParameter('kernel.project_dir')) . '/public/fonts';
    }

    // Dompdf ne peut lire que les polices du site (public/fonts) et met leurs métriques en cache dans var/dompdf
    private function dompdfOptions(): Options
    {
        $fontCache = $this->getParameter('kernel.project_dir') . '/var/dompdf';
        if (!is_dir($fontCache)) {
            mkdir($fontCache, 0775, true);
        }

        return (new Options())
            ->setChroot([$this->fontDir()])
            ->setFontDir($fontCache)
            ->setFontCache($fontCache);
    }
}
