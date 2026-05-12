<?php

namespace Prodocente\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Catálogo de cursos en la base prodocente (solo lectura / alta desde ese sistema).
 *
 * @ORM\Entity
 * @ORM\Table(name="curso")
 */
class Curso
{
    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\Column(type="string", length=255)
     */
    private $nombre;

    /**
     * @ORM\Column(type="boolean", options={"default": true})
     */
    private $activo = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNombre(): ?string
    {
        return $this->nombre;
    }

    public function setNombre(string $nombre): self
    {
        $this->nombre = $nombre;

        return $this;
    }

    public function getActivo(): ?bool
    {
        return $this->activo;
    }

    public function setActivo(bool $activo): self
    {
        $this->activo = $activo;

        return $this;
    }

    public function __toString()
    {
        return (string) $this->nombre;
    }
}
