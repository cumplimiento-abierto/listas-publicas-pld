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

    /** Art. 69: fines reduced under article 74 of the CFF */
    case ReducedFines = '69-reduccion-multas';

    /** Art. 69: surcharges reduced under article 21 of the CFF */
    case ReducedSurcharges = '69-reduccion-recargos';

    /** Art. 69: tax debts waived in a bankruptcy, article 146-B of the CFF */
    case BankruptcyWaivers = '69-condonados-concurso';

    /** Art. 69: tax debts waived by the decrees of 2015 */
    case DecreeWaivers = '69-condonados-decreto';

    /** Art. 69: investments returned to Mexico */
    case ReturnedInvestments = '69-retorno-inversiones';

    /** Art. 69: public entities that did not file their tax returns */
    case NonFilingPublicEntities = '69-entes-publicos-omisos';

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
            self::Article69B => self::SAT . 'Documents_AGAFF/Listado_completo_69-B.csv',
            self::Article69BBis => self::SAT . 'Documents_AGGC/Listado_69_B_Bis_Completo.csv',
            self::FirmDebts => self::SAT . 'Documents_AGR/Firmes.csv',
            self::EnforceableDebts => self::SAT . 'Documents_AGR/Exigibles.csv',
            self::NotLocated => self::SAT . 'Documents_AGR/No_localizados.csv',
            self::CancelledDebts => self::SAT . 'Documents_AGR/Cancelados.csv',
            self::Convictions => self::SAT . 'Documents_AGR/Sentencias.csv',
            self::RevokedSeals => self::SAT . 'Documents_AGR/CSDsinefectos.csv',
            self::ReducedFines => self::SAT . 'Documents_AGR/ReduccionArt74CFF.csv',
            self::ReducedSurcharges => self::SAT . 'Cifras_SAT/Indef/Condonadosart21CFF.csv',
            self::BankruptcyWaivers => self::SAT . 'Cifras_SAT/Indef/Condonadosart146BCFF.csv',
            self::DecreeWaivers => self::SAT . 'Cifras_SAT/Indef/CondonadosporDecreto.csv',
            self::ReturnedInvestments => self::SAT . 'Cifras_SAT/Indef/Retornoinversiones.csv',
            self::NonFilingPublicEntities => self::SAT . 'Documents_AGR/EntespublicosydeGobiernoomisos.csv',
            self::OfacSdn => self::OFAC . 'SDN.XML',
            self::OfacConsolidated => self::OFAC . 'CONSOLIDATED.XML',
            self::UnitedNations => 'https://scsanctions.un.org/resources/xml/en/consolidated.xml',
        };
    }

    /**
     * A name to save the list, different for each one: the sources repeat theirs, and "CONSOLIDATED.XML" and
     * "consolidated.xml" are the same file on Windows and macOS.
     */
    public function fileName(): string
    {
        return $this->value . strtolower((string) strrchr($this->url(), '.'));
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
