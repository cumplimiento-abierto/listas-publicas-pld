<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

enum PublicationMedium: string
{
    case SatPage = 'Página del SAT';

    /** Diario Oficial de la Federación */
    case Dof = 'DOF';
}
