<?php

namespace App\Entity;

use App\Repository\GameRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: GameRepository::class)]
class Game
{
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_FINISHED    = 'finished';

    // Identifiant public utilisé dans les adresses : 96 bits aléatoires, impossible à deviner ou à parcourir
    public const PUBLIC_ID_PATTERN = '[0-9a-f]{24}';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 24, unique: true)]
    private string $publicId;

    #[ORM\Column]
    private ?\DateTime $created_at = null;

    #[ORM\Column(length: 255)]
    private ?string $status = null;

    /**
     * @var Collection<int, Team>
     */
    #[ORM\OneToMany(targetEntity: Team::class, mappedBy: 'game', orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $teams;

    #[ORM\ManyToOne]
    private ?Team $winnerTeam = null;

    /**
     * @var Collection<int, GamePlayer>
     */
    #[ORM\OneToMany(targetEntity: GamePlayer::class, mappedBy: 'game')]
    private Collection $gamePlayers;

    /**
     * @var Collection<int, Manche>
     */
    #[ORM\OneToMany(targetEntity: Manche::class, mappedBy: 'game', orphanRemoval: true)]
    #[ORM\OrderBy(['number' => 'ASC'])]
    private Collection $manches;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Team $serviceTeam = null;

    // Règles de score, réglées à la création du match
    #[ORM\Column(options: ['default' => 25])]
    private int $set_points = 25;

    #[ORM\Column(options: ['default' => 15])]
    private int $decisive_set_points = 15;

    #[ORM\Column(options: ['default' => 3])]
    private int $sets_to_win = 3;

    // Club du match ; null pour un match rapide (public)
    #[ORM\ManyToOne(inversedBy: 'games')]
    private ?Club $club = null;

    public function __construct()
    {
        $this->publicId = bin2hex(random_bytes(12));
        $this->teams = new ArrayCollection();
        $this->gamePlayers = new ArrayCollection();
        $this->manches = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPublicId(): string
    {
        return $this->publicId;
    }


    public function getCreatedAt(): ?\DateTime
    {
        return $this->created_at;
    }

    public function setCreatedAt(\DateTime $created_at): static
    {
        $this->created_at = $created_at;

        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getClub(): ?Club
    {
        return $this->club;
    }

    public function setClub(?Club $club): static
    {
        $this->club = $club;

        return $this;
    }

    public function getSetPoints(): int
    {
        return $this->set_points;
    }

    public function setSetPoints(int $set_points): static
    {
        $this->set_points = $set_points;

        return $this;
    }

    public function getDecisiveSetPoints(): int
    {
        return $this->decisive_set_points;
    }

    public function setDecisiveSetPoints(int $decisive_set_points): static
    {
        $this->decisive_set_points = $decisive_set_points;

        return $this;
    }

    public function getSetsToWin(): int
    {
        return $this->sets_to_win;
    }

    public function setSetsToWin(int $sets_to_win): static
    {
        $this->sets_to_win = $sets_to_win;

        return $this;
    }

    /**
     * @return Collection<int, Team>
     */
    public function getTeams(): Collection
    {
        return $this->teams;
    }

    public function addTeam(Team $team): static
    {
        if (!$this->teams->contains($team)) {
            $this->teams->add($team);
            $team->setGame($this);
        }

        return $this;
    }

    public function removeTeam(Team $team): static
    {
        if ($this->teams->removeElement($team)) {
            // set the owning side to null (unless already changed)
            if ($team->getGame() === $this) {
                $team->setGame(null);
            }
        }

        return $this;
    }

    public function getWinnerTeam(): ?Team
    {
        return $this->winnerTeam;
    }

    public function setWinnerTeam(?Team $winnerTeam): static
    {
        $this->winnerTeam = $winnerTeam;

        return $this;
    }

    /**
     * @return Collection<int, GamePlayer>
     */
    public function getGamePlayers(): Collection
    {
        return $this->gamePlayers;
    }

    public function addGamePlayer(GamePlayer $gamePlayer): static
    {
        if (!$this->gamePlayers->contains($gamePlayer)) {
            $this->gamePlayers->add($gamePlayer);
            $gamePlayer->setGame($this);
        }

        return $this;
    }

    public function removeGamePlayer(GamePlayer $gamePlayer): static
    {
        if ($this->gamePlayers->removeElement($gamePlayer)) {
            // set the owning side to null (unless already changed)
            if ($gamePlayer->getGame() === $this) {
                $gamePlayer->setGame(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Manche>
     */
    public function getManches(): Collection
    {
        return $this->manches;
    }

    public function addManche(Manche $set): static
    {
        if (!$this->manches->contains($set)) {
            $this->manches->add($set);
            $set->setGame($this);
        }

        return $this;
    }

    public function removeManche(Manche $set): static
    {
        if ($this->manches->removeElement($set)) {
            // set the owning side to null (unless already changed)
            if ($set->getGame() === $this) {
                $set->setGame(null);
            }
        }

        return $this;
    }

    public function getServiceTeam(): ?Team
    {
        return $this->serviceTeam;
    }

    public function setServiceTeam(?Team $serviceTeam): static
    {
        $this->serviceTeam = $serviceTeam;

        return $this;
    }

    // ── Règles et état du match ────────────────────────────────────────────

    public function getTeam1(): ?Team
    {
        return $this->teams->first() ?: null;
    }

    public function getTeam2(): ?Team
    {
        return $this->teams->count() > 1 ? $this->teams->last() : null;
    }

    // Vrai si l'équipe est l'une des deux équipes de ce match
    public function hasTeam(?Team $team): bool
    {
        return $team !== null && $team->getGame() === $this;
    }

    public function hasManche(?Manche $manche): bool
    {
        return $manche !== null && $manche->getGame() === $this;
    }

    // Participation d'un joueur à ce match (éventuellement dans une équipe donnée)
    public function findGamePlayer(?Player $player, ?Team $team = null): ?GamePlayer
    {
        foreach ($this->gamePlayers as $gamePlayer) {
            if ($gamePlayer->getPlayer() === $player && ($team === null || $gamePlayer->getTeam() === $team)) {
                return $gamePlayer;
            }
        }

        return null;
    }

    // Set en cours, ou null si le match est terminé
    public function getCurrentManche(): ?Manche
    {
        foreach ($this->manches as $manche) {
            if (!$manche->isFinished()) {
                return $manche;
            }
        }

        return null;
    }

    // Set affiché sur le tableau de marque : celui en cours, sinon le dernier joué
    public function getDisplayedManche(): ?Manche
    {
        return $this->getCurrentManche() ?? ($this->manches->last() ?: null);
    }

    public function countSetsWon(?Team $team): int
    {
        return $team ? $this->manches->filter(fn(Manche $m) => $m->getWinnerTeam() === $team)->count() : 0;
    }

    public function isFinished(): bool
    {
        return $this->status === self::STATUS_FINISHED;
    }
}
