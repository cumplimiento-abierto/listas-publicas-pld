<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

/**
 * Why a record of a list is not returned.
 *
 * @see ListReader::read() to know how many there were.
 */
enum SkipReason: string
{
    /** SAT replaced the data with "XXXXXXXXXXXX" by court order */
    case HiddenRfc = 'rfc-oculto';

    /** The RFC of the general public or of all foreigners: it does not identify anybody */
    case SharedRfc = 'rfc-generico';

    /** Empty, incomplete or badly written */
    case InvalidRfc = 'rfc-invalido';

    /** OFAC also lists ships and aircraft: they are not people nor companies */
    case VesselOrAircraft = 'barco-o-aeronave';

    /** OFAC does not say what it is, or it is something new */
    case UnknownType = 'tipo-desconocido';
}
