<?php

namespace App\Entity;

use App\Repository\TeamRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

// Équipe engagée dans un match (copie propre à ce match, éventuellement liée à une équipe du club)
#[ORM\Entity(repositoryClass: TeamRepository::class)]
class Team
{
    public const MIN_COURT_SIZE = 1;
    public const MAX_COURT_SIZE = 6;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\ManyToOne(inversedBy: 'teams')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Game $game = null;

    // Nombre de joueurs sur le terrain (1 à 6)
    #[ORM\Column(options: ['default' => 6])]
    private int $court_size = 6;

    // Équipe du club représentée dans ce match ; null pour une équipe saisie à la main
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?ClubTeam $clubTeam = null;

    /**
     * @var Collection<int, GamePlayer>
     */
    #[ORM\OneToMany(targetEntity: GamePlayer::class, mappedBy: 'team')]
    private Collection $gamePlayers;

    public function __construct()
    {
        $this->gamePlayers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getGame(): ?Game
    {
        return $this->game;
    }

    public function setGame(?Game $game): static
    {
        $this->game = $game;

        return $this;
    }

    public function getClubTeam(): ?ClubTeam
    {
        return $this->clubTeam;
    }

    public function setClubTeam(?ClubTeam $clubTeam): static
    {
        $this->clubTeam = $clubTeam;

        return $this;
    }

    public function getCourtSize(): int
    {
        return $this->court_size;
    }

    // Borné entre 1 et 6 joueurs
    public function setCourtSize(int $court_size): static
    {
        $this->court_size = max(self::MIN_COURT_SIZE, min(self::MAX_COURT_SIZE, $court_size));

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
            $gamePlayer->setTeam($this);
        }

        return $this;
    }

    public function removeGamePlayer(GamePlayer $gamePlayer): static
    {
        if ($this->gamePlayers->removeElement($gamePlayer) && $gamePlayer->getTeam() === $this) {
            $gamePlayer->setTeam(null);
        }

        return $this;
    }
}
