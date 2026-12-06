<?php

namespace App\Entity;

use App\Repository\ClubRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ClubRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_CLUB_INVITE_CODE', fields: ['invite_code'])]
#[ORM\UniqueConstraint(name: 'UNIQ_CLUB_PLAYER_INVITE_CODE', fields: ['player_invite_code'])]
// Nom unique : la collation de la base ignore majuscules et accents (« club test » = « Club Tést »)
#[ORM\UniqueConstraint(name: 'UNIQ_CLUB_NAME', fields: ['name'])]
class Club
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public const NAME_MAX_LENGTH = 150;

    #[ORM\Column(length: self::NAME_MAX_LENGTH)]
    private ?string $name = null;

    // Codes à transmettre pour rejoindre le club : comme coach, ou comme joueur
    #[ORM\Column(length: 12)]
    private ?string $invite_code = null;

    #[ORM\Column(length: 12)]
    private ?string $player_invite_code = null;

    #[ORM\Column]
    private ?\DateTime $created_at = null;

    /**
     * @var Collection<int, ClubMember>
     */
    #[ORM\OneToMany(targetEntity: ClubMember::class, mappedBy: 'club', orphanRemoval: true)]
    private Collection $members;

    /**
     * @var Collection<int, ClubTeam>
     */
    #[ORM\OneToMany(targetEntity: ClubTeam::class, mappedBy: 'club', orphanRemoval: true)]
    #[ORM\OrderBy(['name' => 'ASC'])]
    private Collection $teams;

    /**
     * @var Collection<int, Player>
     */
    #[ORM\OneToMany(targetEntity: Player::class, mappedBy: 'club')]
    #[ORM\OrderBy(['name' => 'ASC'])]
    private Collection $players;

    /**
     * @var Collection<int, Game>
     */
    #[ORM\OneToMany(targetEntity: Game::class, mappedBy: 'club')]
    #[ORM\OrderBy(['created_at' => 'DESC'])]
    private Collection $games;

    public function __construct()
    {
        $this->members = new ArrayCollection();
        $this->teams = new ArrayCollection();
        $this->players = new ArrayCollection();
        $this->games = new ArrayCollection();
    }

    /**
     * @return Collection<int, Game>
     */
    public function getGames(): Collection
    {
        return $this->games;
    }

    public static function generateInviteCode(): string
    {
        // Sans 0/O/1/I pour éviter les confusions à la saisie
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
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

    public function getInviteCode(): ?string
    {
        return $this->invite_code;
    }

    public function setInviteCode(string $invite_code): static
    {
        $this->invite_code = $invite_code;

        return $this;
    }

    public function getPlayerInviteCode(): ?string
    {
        return $this->player_invite_code;
    }

    public function setPlayerInviteCode(string $player_invite_code): static
    {
        $this->player_invite_code = $player_invite_code;

        return $this;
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

    /**
     * @return Collection<int, ClubMember>
     */
    public function getMembers(): Collection
    {
        return $this->members;
    }

    /**
     * @return Collection<int, ClubTeam>
     */
    public function getTeams(): Collection
    {
        return $this->teams;
    }

    /**
     * @return Collection<int, Player>
     */
    public function getPlayers(): Collection
    {
        return $this->players;
    }
}
