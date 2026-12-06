<?php

namespace App\Entity;

use App\Repository\ClubMemberRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ClubMemberRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_CLUB_MEMBER', fields: ['club', 'user'])]
#[ORM\UniqueConstraint(name: 'UNIQ_CLUB_MEMBER_PLAYER', fields: ['player'])]
class ClubMember
{
    // admin : gère le club et ses membres, en plus des droits du coach
    // coach : gère équipes, joueurs et matchs
    // player : consulte le club, les matchs et les statistiques, sans rien modifier
    public const ROLE_ADMIN  = 'admin';
    public const ROLE_COACH  = 'coach';
    public const ROLE_PLAYER = 'player';
    public const ROLES = [self::ROLE_ADMIN, self::ROLE_COACH, self::ROLE_PLAYER];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'members')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Club $club = null;

    #[ORM\ManyToOne(inversedBy: 'memberships')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    #[ORM\Column(length: 20)]
    private string $role = self::ROLE_PLAYER;

    #[ORM\Column]
    private ?\DateTime $joined_at = null;

    // Fiche joueur du club correspondant à ce compte (comptes joueurs)
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Player $player = null;

    public function getPlayer(): ?Player
    {
        return $this->player;
    }

    public function setPlayer(?Player $player): static
    {
        $this->player = $player;

        return $this;
    }

    public function isCoach(): bool
    {
        return $this->role === self::ROLE_COACH;
    }

    public function isPlayer(): bool
    {
        return $this->role === self::ROLE_PLAYER;
    }

    // Peut modifier équipes, joueurs et matchs
    public function canManage(): bool
    {
        return $this->isAdmin() || $this->isCoach();
    }

    public function getRoleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_COACH => 'Coach',
            default          => 'Joueur',
        };
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function setRole(string $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function getJoinedAt(): ?\DateTime
    {
        return $this->joined_at;
    }

    public function setJoinedAt(\DateTime $joined_at): static
    {
        $this->joined_at = $joined_at;

        return $this;
    }
}
