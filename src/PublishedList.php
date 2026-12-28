<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

/**
 * The public lists this library can download.
 *
 * @see SatPublicationPage to get the current address when SAT moves a file.
 */
enum PublishedList: string
{
    /** Art. 69-B: issuers of simulated operations (EFOS), with every situation */
    case Article69B = '69-b';

    /** Art. 69-B Bis: undue transfer of tax losses */
    case Article69BBis = '69-b-bis';

    /** Art. 69: firm tax debts */
    case FirmDebts = '69-firmes';

    /** Art. 69: enforceable tax debts */
    case EnforceableDebts = '69-exigibles';

    /** Art. 69: not located at their tax address */
    case NotLocated = '69-no-localizados';

    /** Art. 69: tax debts written off */
    case CancelledDebts = '69-cancelados';

    /** Art. 69: convicted of a tax crime */
    case Convictions = '69-sentencias';

    /** Art. 69: digital seal certificate (CSD) revoked */
    case RevokedSeals = '69-csd-sin-efectos';

    /** OFAC (United States): specially designated nationals and blocked persons */
    case OfacSdn = 'ofac-sdn';

    /** OFAC (United States): the other sanctions lists, consolidated */
    case OfacConsolidated = 'ofac-consolidada';

    /** United Nations Security Council: consolidated list */
    case UnitedNations = 'onu';

    private const SAT = 'https://wu1agsprosta001.blob.core.windows.net/agsc-publicaciones/Datos_abiertos/';

    private const OFAC = 'https://sanctionslistservice.ofac.treas.gov/api/PublicationPreview/exports/';

    /** Known address, checked on 2026-12-28. SAT moves these files from time to time. */
    public function url(): string
    {
        return match ($this) {
            self::OfacSdn, self::OfacConsolidated => self::OFAC,
            self::UnitedNations => 'https://scsanctions.un.org/resources/xml/en/',
            self::Article69B => self::SAT . 'Documents_AGAFF/',
            self::Article69BBis => self::SAT . 'Documents_AGGC/',
            default => self::SAT . 'Documents_AGR/',
        } . $this->fileName();
    }

    public function fileName(): string
    {
        return match ($this) {
            self::Article69B => 'Listado_completo_69-B.csv',
            self::Article69BBis => 'Listado_69_B_Bis_Completo.csv',
            self::FirmDebts => 'Firmes.csv',
            self::EnforceableDebts => 'Exigibles.csv',
            self::NotLocated => 'No_localizados.csv',
            self::CancelledDebts => 'Cancelados.csv',
            self::Convictions => 'Sentencias.csv',
            self::RevokedSeals => 'CSDsinefectos.csv',
            self::OfacSdn => 'SDN.XML',
            self::OfacConsolidated => 'CONSOLIDATED.XML',
            self::UnitedNations => 'consolidated.xml',
        };
    }

    public function reader(): ListReader
    {
        return match ($this) {
            self::OfacSdn, self::OfacConsolidated => new OfacReader(),
            self::UnitedNations => new UnitedNationsReader(),
            default => new SatReader(),
        };
    }
}
