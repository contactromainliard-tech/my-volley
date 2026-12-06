<?php

namespace App\Entity;

use App\Repository\MancheRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MancheRepository::class)]
class Manche
{
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_FINISHED    = 'finished';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'manches')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Game $game = null;

    #[ORM\Column]
    private ?int $number = null;

    #[ORM\Column]
    private ?int $score_team1 = null;

    #[ORM\Column]
    private ?int $score_team2 = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Team $winnerTeam = null;

    #[ORM\Column(length: 255)]
    private ?string $status = null;

    /**
     * @var Collection<int, Point>
     */
    #[ORM\OneToMany(targetEntity: Point::class, mappedBy: 'manche', orphanRemoval: true)]
    #[ORM\OrderBy(['sequence_number' => 'ASC', 'id' => 'ASC'])]
    private Collection $points;

    #[ORM\ManyToOne]
    private ?Team $startingServiceTeam = null;

    public function __construct()
    {
        $this->points = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getNumber(): ?int
    {
        return $this->number;
    }

    public function setNumber(int $number): static
    {
        $this->number = $number;

        return $this;
    }

    public function getScoreTeam1(): ?int
    {
        return $this->score_team1;
    }

    public function setScoreTeam1(int $score_team1): static
    {
        $this->score_team1 = $score_team1;

        return $this;
    }

    public function getScoreTeam2(): ?int
    {
        return $this->score_team2;
    }

    public function setScoreTeam2(int $score_team2): static
    {
        $this->score_team2 = $score_team2;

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

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    /**
     * @return Collection<int, Point>
     */
    public function getPoints(): Collection
    {
        return $this->points;
    }

    public function addPoint(Point $point): static
    {
        if (!$this->points->contains($point)) {
            $this->points->add($point);
            $point->setManche($this);
        }

        return $this;
    }

    public function removePoint(Point $point): static
    {
        if ($this->points->removeElement($point)) {
            // set the owning side to null (unless already changed)
            if ($point->getManche() === $this) {
                $point->setManche(null);
            }
        }

        return $this;
    }

    public function getStartingServiceTeam(): ?Team
    {
        return $this->startingServiceTeam;
    }

    public function setStartingServiceTeam(?Team $startingServiceTeam): static
    {
        $this->startingServiceTeam = $startingServiceTeam;

        return $this;
    }

    // Nouveau set à 0-0, rattaché au match
    public static function start(Game $game, int $number, ?Team $startingServiceTeam = null): self
    {
        $manche = (new self())
            ->setNumber($number)
            ->setScoreTeam1(0)
            ->setScoreTeam2(0)
            ->setStatus(self::STATUS_IN_PROGRESS)
            ->setStartingServiceTeam($startingServiceTeam);
        $game->addManche($manche);

        return $manche;
    }

    // ── État du set ────────────────────────────────────────────────────────

    public function isFinished(): bool
    {
        return $this->status === self::STATUS_FINISHED;
    }

    /**
     * Points non annulés, dans l'ordre du jeu
     *
     * @return Collection<int, Point>
     */
    public function getActivePoints(): Collection
    {
        return $this->points->filter(fn(Point $p) => !$p->isCancelled());
    }

    public function getLastActivePoint(): ?Point
    {
        return $this->getActivePoints()->last() ?: null;
    }

    public function countPointsFor(?Team $team): int
    {
        return $team ? $this->getActivePoints()->filter(fn(Point $p) => $p->getTeam() === $team)->count() : 0;
    }
}
