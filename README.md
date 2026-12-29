# cumplimiento-abierto/listas-publicas-pld

> Descarga, lee y compara las listas públicas que se revisan en la prevención de lavado de dinero (PLD): SAT, OFAC y ONU

:us: The documentation of this project is in Spanish, as this is the natural language for the intended audience.

## Qué hace

- **Descarga** cada lista de su fuente oficial, sin captcha ni contraseña. Lee completo el archivo nuevo antes de reemplazar tu
  copia: una página de error o un archivo cortado nunca la dañan.
- **Lee** cada lista renglón por renglón, sin cargarla en memoria.
- **Compara** a tus personas y empresas con las listas de sanciones, por RFC, CURP y nombre, aunque lo hayan escrito distinto.

| Lista                                           | `PublishedList`    |
|-------------------------------------------------|--------------------|
| SAT 69-B, operaciones simuladas (EFOS)          | `Article69B`       |
| SAT 69-B Bis, transmisión indebida de pérdidas  | `Article69BBis`    |
| SAT 69, créditos fiscales firmes                | `FirmDebts`        |
| SAT 69, créditos fiscales exigibles             | `EnforceableDebts` |
| SAT 69, no localizados                          | `NotLocated`       |
| SAT 69, créditos fiscales cancelados            | `CancelledDebts`   |
| SAT 69, sentencia condenatoria por delito fiscal | `Convictions`      |
| SAT 69, sello digital (CSD) sin efectos         | `RevokedSeals`     |
| OFAC, personas bloqueadas (SDN)                 | `OfacSdn`          |
| OFAC, las demás listas (consolidada)            | `OfacConsolidated` |
| ONU, lista consolidada del Consejo de Seguridad | `UnitedNations`    |

No incluye la Lista de Personas Bloqueadas de la UIF, porque no es pública.

## Instalación

Agrega el repositorio a tu `composer.json`:

```json
{
    "repositories": [
        {"type": "vcs", "url": "https://github.com/cumplimiento-abierto/listas-publicas-pld"}
    ]
}
```

```shell
composer require cumplimiento-abierto/listas-publicas-pld
```

## Descargar

```php
use CumplimientoAbierto\ListasPublicasPld\ListDownloader;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;

$list = (new ListDownloader())->download(PublishedList::OfacSdn, 'listas/ofac-sdn.xml');

echo $list->records, ' registros al ', $list->updatedAt?->format('d/m/Y'), PHP_EOL;
```

Para usar tu propio cliente HTTP (tiempos de espera, proxy), pásalo al constructor: `new ListDownloader($client)`.

## Comparar con OFAC y ONU

```php
use CumplimientoAbierto\ListasPublicasPld\Matcher;
use CumplimientoAbierto\ListasPublicasPld\Subject;

$matcher = new Matcher([
    'cliente 7' => new Subject('Juan Antonio Prueba Inventado', isIndividual: true, birthYear: 1965, rfc: 'PUIJ650731AB1'),
    'cliente 8' => new Subject('Inventada del Norte', isIndividual: false),
]);

foreach (PublishedList::OfacSdn->reader()->read('listas/ofac-sdn.xml') as $party) {
    foreach ($matcher->match($party) as $key => $match) {
        if (! $match->isAnotherAge) {
            echo $key, ' se parece a ', $match->listedName, ' (', $party->id, ')', PHP_EOL;
        }
    }
}
```

**Una coincidencia no es una acusación**: alguien tiene que revisarla antes de decidir.

### La regla

El mismo RFC o la misma CURP siempre coinciden. Por nombre:

- **Personas:** todas las palabras del nombre más corto están en el otro, en cualquier orden y mínimo dos. Si el más corto tiene
  tres o más, una de ellas puede tener una sola letra distinta.
- **Empresas:** todas las palabras del nombre más corto están en el otro, mínimo dos y una que no sea genérica ("Grupo",
  "Comercializadora"); o las dos tienen las mismas palabras.
- No cuentan los acentos, las partículas ("de la"), el tipo de sociedad ("S.A. de C.V.") ni las letras que suenan igual.
- `isAnotherAge` avisa que se llama igual pero nació en otro año, con uno de margen. Si la lista no trae la fecha, o dice que es
  aproximada, nadie se descarta.

### Qué tan bien funciona

Medida el 28 de diciembre de 2026 contra OFAC y ONU, con 20,000 personas y 20,000 empresas publicadas por el SAT:

| Falsas alarmas por cada 1,000  |     |
|--------------------------------|-----|
| Personas, con año de nacimiento | 0.4 |
| Personas, sin año de nacimiento | 7.6 |
| Empresas                       | 1.7 |

Por eso conviene dar siempre el año de nacimiento: sale del RFC o de la CURP. Y con 713 mexicanos sancionados por OFAC,
buscados con el nombre escrito de otra forma:

| Los encuentra                            |         |
|------------------------------------------|---------|
| Apellidos primero, o con acentos         | 100 %   |
| Con un nombre de más o de menos          | 100 %   |
| Sin el segundo apellido                  | 99 %    |
| Con una letra distinta                   | 95 %    |

No encuentra a quien cambió dos letras o más de una palabra, ni a quien sólo se conoce por su apodo.

## Leer las listas del SAT

En estas listas todos traen RFC: búscalo directo, sin comparar nombres.

```php
foreach (PublishedList::Article69B->reader()->read('listas/69-b.csv') as $taxpayer) {
    // $taxpayer->since es la fecha de publicación de esa situación, primero la del DOF
    // $taxpayer->row tiene todas las columnas del renglón, por su encabezado
    echo $taxpayer->rfc, ' ', $taxpayer->name, ' ', $taxpayer->situation, PHP_EOL;
}
```

- **Un RFC puede venir varias veces en la misma lista**, incluso con situaciones distintas: cada renglón es otro
  procedimiento. Si te quedas con el último, puedes perder un "Definitivo".
- **En el 69-B no todos son "Definitivo".** También vienen los que desvirtuaron o ganaron un juicio: revisa `situation`.
- **Hay renglones cuyo RFC no identifica a nadie**, y se omiten: el SAT oculta algunos con `XXXXXXXXXXXX`, y otros traen el
  genérico de extranjeros (`XEXX010101000`), que marcaría a cualquier extranjero.
- **El 69-B sale con retraso.** Cada corte se publica alrededor de mes y medio después.

### Cuando el SAT mueve los archivos

En 2026 cambió las direcciones y dejó en línea las anteriores, con datos viejos y sin avisar. Compara con la página oficial
antes de descargar:

```php
use CumplimientoAbierto\ListasPublicasPld\SatPublicationPage;

$url = (new SatPublicationPage())->links()[PublishedList::Article69B->value] ?? null;
$list = (new ListDownloader())->download(PublishedList::Article69B, 'listas/69-b.csv', $url);
```

## Saber si una lista cambió

- El 69-B, el 69-B Bis y las de OFAC traen su fecha: `DownloadedList::$updatedAt`.
- Las demás del SAT no la traen: usa `DownloadedList::$modifiedAt`.
- **La ONU genera su archivo cada noche**, aunque nada haya cambiado: compara el contenido, no la fecha ni la huella del archivo.

## Errores

Todas las excepciones extienden de `ListException`, y en todas tu copia anterior queda intacta:

- `DownloadException`: no se pudo descargar. Si dice `cURL error 60`, tu almacén de certificados es viejo: actualiza el
  `cacert.pem` de PHP. OFAC necesita uno de 2024 o posterior. **No apagues la verificación.**
- `UnreadableListException`: el archivo no es esa lista, o está cortado.

## Compatibilidad

| Versión | PHP                | Guzzle     |
|---------|--------------------|------------|
| 0.1.0   | 8.2, 8.3, 8.4, 8.5 | 7.10 u 8.3 |

Usamos [Versionado Semántico 2.0.0](docs/SEMVER.md).

## Aviso

Este proyecto no pertenece ni representa al SAT, a la OFAC ni a la ONU. Confirma en la fuente oficial antes de tomar una decisión
sobre alguien. Usarlo no sustituye tus obligaciones de prevención de lavado de dinero.

## Contribuciones

Son bienvenidas. Lee [CONTRIBUTING](CONTRIBUTING.md) y el [CHANGELOG](docs/CHANGELOG.md).

## Licencia

MIT. Consulta [LICENSE](LICENSE).
