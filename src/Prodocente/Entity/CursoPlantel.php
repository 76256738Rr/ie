<?php

namespace Prodocente\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Relación curso ↔ plantel (plantel_id = id en public.plantel de la base IIE).
 *
 * @ORM\Entity
 * @ORM\Table(
 *     name="curso_plantel",
 *     uniqueConstraints={
 *         @ORM\UniqueConstraint(name="uniq_curso_plantel", columns={"curso_id", "plantel_id"})
 *     }
 * )
 */
class CursoPlantel
{
    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\ManyToOne(targetEntity=Curso::class)
     * @ORM\JoinColumn(name="curso_id", referencedColumnName="id", nullable=false, onDelete="CASCADE")
     */
    private $curso;

    /**
     * @ORM\Column(name="plantel_id", type="integer")
     */
    private $plantelId;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCurso(): ?Curso
    {
        return $this->curso;
    }

    public function setCurso(?Curso $curso): self
    {
        $this->curso = $curso;

        return $this;
    }

    public function getPlantelId(): ?int
    {
        return $this->plantelId;
    }

    public function setPlantelId(int $plantelId): self
    {
        $this->plantelId = $plantelId;

        return $this;
    }
}
