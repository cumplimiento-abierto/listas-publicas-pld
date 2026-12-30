# cumplimiento-abierto/listas-publicas-pld

[![CI][badge-build]][build]
[![Versión][badge-version]][packagist]
[![PHP][badge-php]][packagist]
[![Licencia][badge-license]](LICENSE)

> Descarga, lee y compara las listas públicas que se revisan en la prevención de lavado de dinero (PLD): SAT, OFAC y ONU

:us: The documentation of this project is in Spanish, as this is the natural language for the intended audience.

## Qué hace

- **Descarga** cada lista de su fuente oficial, sin captcha ni contraseña, una por una o varias a la vez. Lee completo el archivo
  nuevo antes de reemplazar tu copia: no la cambia por una página de error, un archivo dañado o una lista con muchos menos
  registros.
- **Lee** cada lista renglón por renglón, con menos de 2 MB de memoria: situación y fechas del 69-B, documentos, domicilios y
  alias de OFAC y de la ONU.
- **Compara** a tus personas y empresas con las listas: por RFC, CURP y nombre con las de sanciones, aunque lo hayan escrito
  distinto, y por RFC con las del SAT.

| Lista                                            | `PublishedList`           |
|--------------------------------------------------|---------------------------|
| SAT 69-B, operaciones simuladas (EFOS)           | `Article69B`              |
| SAT 69-B Bis, transmisión indebida de pérdidas   | `Article69BBis`           |
| SAT 69, créditos fiscales firmes                 | `FirmDebts`               |
| SAT 69, créditos fiscales exigibles              | `EnforceableDebts`        |
| SAT 69, no localizados                           | `NotLocated`              |
| SAT 69, créditos fiscales cancelados             | `CancelledDebts`          |
| SAT 69, sentencia condenatoria por delito fiscal | `Convictions`             |
| SAT 69, sello digital (CSD) sin efectos          | `RevokedSeals`            |
| SAT 69, reducción de multas                      | `ReducedFines`            |
| SAT 69, reducción de recargos                    | `ReducedSurcharges`       |
| SAT 69, condonados en concurso mercantil         | `BankruptcyWaivers`       |
| SAT 69, condonados por decreto                   | `DecreeWaivers`           |
| SAT 69, retorno de inversiones                   | `ReturnedInvestments`     |
| SAT 69, entes públicos y de gobierno omisos      | `NonFilingPublicEntities` |
| OFAC, personas bloqueadas (SDN)                  | `OfacSdn`                 |
| OFAC, las demás listas (consolidada)             | `OfacConsolidated`        |
| ONU, lista consolidada del Consejo de Seguridad  | `UnitedNations`           |

No incluye la Lista de Personas Bloqueadas de la UIF, porque no es pública.

## Instalación

```shell
composer require cumplimiento-abierto/listas-publicas-pld
```

## Desde la terminal

Sin escribir código:

```shell
php vendor/bin/listas-pld descargar
php vendor/bin/listas-pld buscar Juan Antonio Prueba Inventado PUIJ650731AB1
php vendor/bin/listas-pld comparar clientes.csv
```

Las listas se guardan en la carpeta `listas`; cámbiala con `--carpeta`. Para limitar las listas, usa sus nombres:
`descargar 69-b onu`, `buscar ... --lista=69-b`. Los ves todos con `php vendor/bin/listas-pld help descargar`.

- **`descargar`** es lo único que usa internet. La siguiente vez sólo baja lo que cambió, y toma las direcciones vigentes de la
  página del SAT.
- **`buscar`** reconoce por su cuenta el RFC y la CURP; lo demás es el nombre. **Da los dos, RFC y nombre:** las del SAT se buscan
  por RFC, y en las de OFAC y la ONU casi nadie lo trae. Ayuda también `--nacimiento=1965`. Sin nada, te pide los datos, y así no
  quedan en el historial de la terminal. Hazlo así si el RFC lleva `&`: la terminal cortaría la orden ahí.
- **`comparar`** lee un CSV de Excel con las columnas `nombre`, `apellidos`, `razón social`, `rfc`, `curp`, `nacimiento` y `tipo`
  (física o moral). Basta con el nombre o el RFC. Dice qué columnas usó y qué renglones no pudo comparar.
- Quien se llama igual pero nació en otro año sólo se cuenta. Para verlo, agrega `--todas`.
- **Lee los avisos:** ahí dice en qué listas no se buscó y qué datos parecen mal escritos.

`comparar` guarda las coincidencias en `clientes-coincidencias.csv`. Después de tus columnas van `Renglón`, `Lista`, `Fecha de la
lista`, `Coincide por`, `Fuerza`, `Nombre en la lista`, `También conocido como`, `RFC en la lista`, `Nacimiento en la lista`,
`Situación`, `Desde`, `Registro` y `Ficha oficial`. Si algún día hay más, irán al final.

Para guardarlas en otro lugar, usa `--salida`. Si el archivo ya existe, pregunta antes de reemplazarlo; con `--reemplazar` no
pregunta. Cuando no hay nada que guardar, el anterior se queda como estaba.

Para programarlo, usa la ruta completa en `--carpeta` y agrega `--no-interaction` y `--reemplazar`: sin éste, si el archivo ya
existe, no compara nada y sale con 1. El código de salida es:

| Código | `buscar` y `comparar`                                                               | `descargar`                                 |
|--------|-------------------------------------------------------------------------------------|---------------------------------------------|
| 0      | Sin coincidencias. A quien no trae RFC no se le buscó en las del SAT                | Todas se descargaron, o no habían cambiado  |
| 1      | Algo falló o quedó sin comparar. **Puede haber coincidencias:** lee el mensaje       | Alguna falló: queda tu copia anterior       |
| 2      | Hay coincidencias por revisar, aunque algo más haya fallado                         | -                                           |

## Descargar

```php
use CumplimientoAbierto\ListasPublicasPld\ListDownloader;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;

$list = (new ListDownloader())->download(PublishedList::OfacSdn, 'listas/ofac-sdn.xml');

echo $list->records, ' registros al ', $list->updatedAt?->format('d/m/Y'), PHP_EOL;
```

Si la fuente falla un momento, reintenta hasta tres veces, con espera. Para usar tu propio cliente HTTP (tiempos de espera, proxy)
sin perder los reintentos:

```php
use CumplimientoAbierto\ListasPublicasPld\RetryHandler;
use GuzzleHttp\Client;

$client = new Client([
    'handler' => RetryHandler::create(),
    'timeout' => 900,
    'allow_redirects' => ['protocols' => ['https']],
    'proxy' => 'http://proxy.example:8080',
]);
$downloader = new ListDownloader($client);
```

### Varias a la vez

```php
use CumplimientoAbierto\ListasPublicasPld\DownloadedList;

$results = (new ListDownloader())->downloadAll(PublishedList::cases(), 'listas');

foreach ($results as $name => $result) {
    echo $name, ': ', $result instanceof DownloadedList ? $result->records . ' registros' : $result->getMessage(), PHP_EOL;
}
```

La carpeta debe existir. Cada lista se guarda con su `fileName()`: `listas/69-b.csv`, `listas/onu.xml`. Si una falla, su resultado
es la excepción y las demás continúan.

### No repetir lo que no cambió

Guarda lo que devolvió la descarga y pásalo la siguiente vez. Si la fuente tiene el mismo archivo y tu copia sigue intacta, no se
vuelve a bajar:

```php
$saved = is_file('listas/onu.dat') ? file_get_contents('listas/onu.dat') : ''; // si se cortó, la lista se baja completa
$previous = @unserialize($saved, ['allowed_classes' => [DownloadedList::class, PublishedList::class, DateTimeImmutable::class]]) ?: null;
$list = (new ListDownloader())->download(PublishedList::UnitedNations, 'listas/onu.xml', previous: $previous);
file_put_contents('listas/onu.dat', serialize($list));
```

`downloadAll()` recibe en `previous` su propio resultado anterior, o `[]` la primera vez. Guarda sólo las que llegaron, y conserva
lo anterior de las demás:

```php
$previous = array_filter($results, fn ($result) => $result instanceof DownloadedList) + $previous;
```

### Si una lista llega mucho más corta

La fuente puede publicar un archivo incompleto que se lea bien, sólo que con menos registros. Por eso se rechaza la que trae menos
de la mitad de los de tu copia, con `ShrunkenListException`. Revisa la fuente; si de verdad se redujo, acéptala con otro límite:
`new ListDownloader(minimumRatio: 0)`.

**La primera vez no hay con qué comparar:** revisa que `$list->records` tenga sentido.

## Comparar con OFAC y ONU

```php
use CumplimientoAbierto\ListasPublicasPld\Matcher;
use CumplimientoAbierto\ListasPublicasPld\Subject;

$matcher = new Matcher([
    'cliente 7' => new Subject('Juan Antonio Prueba Inventado', isIndividual: true, rfc: 'PUIJ650731AB1'),
    'cliente 8' => new Subject('Inventada del Norte', isIndividual: false),
]);

$found = $matcher->search(PublishedList::OfacSdn->reader()->read('listas/ofac-sdn.xml'));
foreach ($found as $key => $matches) {
    foreach ($matches as $match) {
        if (! $match->isAnotherAge) {
            echo $key, ' se parece a ', $match->listedName, ' (', $match->party->id, '), fuerza ', $match->strength, PHP_EOL;
        }
    }
}
```

**Una coincidencia no es una acusación**: alguien tiene que revisarla antes de decidir. Para comparar un solo registro, usa
`$matcher->match($party)`.

Para revisarla, cada registro (`$match->party`) trae:

| Campo         |                                                                                      |
|---------------|--------------------------------------------------------------------------------------|
| `url`         | Su ficha oficial: la de OFAC, o la de INTERPOL que enlaza la ONU. No todos la tienen |
| `documents`   | Pasaportes y otros documentos, con tipo, número y país                               |
| `addresses`   | Domicilios. Muchos sólo traen el país                                                |
| `weakAliases` | Alias que la fuente considera débiles. No se usan para comparar                      |
| `listedOn`    | Cuándo entró a la lista. Sólo en la ONU                                              |
| `remarks`     | Motivo, relaciones y otros comentarios, en un solo texto y en inglés                 |

De OFAC no se leen los barcos y aeronaves, ni los datos que no son documentos (carteras de criptomonedas, correos, sitios web).

### La regla

El mismo RFC o la misma CURP siempre coinciden. Por nombre:

- **Personas:** todas las palabras del nombre más corto están en el otro, en cualquier orden y mínimo dos. Una repetida ("García
  García") cuenta dos veces. Si el más corto tiene tres o más, una de ellas puede tener una sola letra distinta, si es de cuatro
  letras o más.
- **Empresas:** todas las palabras del nombre más corto están en el otro, mínimo dos y una que no sea genérica ("Grupo",
  "Comercializadora"); o las dos tienen las mismas palabras, en singular o en plural. Una repetida cuenta una vez.
- No cuentan los acentos, las partículas ("de la"), el tipo de sociedad ("S.A. de C.V."), las letras que suenan igual, las
  abreviaturas ("Ma.", "Fco.", "Hdez.") ni la ortografía de un mismo nombre ("Yolanda" e "Iolanda", "Guillermo" y "Giyermo").
- `isAnotherAge` avisa que se llama igual pero nació en otro año, con uno de margen. Si no das el año, sale de la CURP o del
  RFC. Si la lista no trae la fecha, o dice que es aproximada, nadie se descarta.

### Qué revisar primero

`reason` dice por qué coincidió: `Rfc`, `Curp`, `SameWords` (las mismas palabras), `PartOfName` (un nombre está dentro del otro) u
`OneLetter` (una letra distinta). `strength` dice qué tan fuerte es, y `search()` ya las ordena:

| `strength` |                                                                                       |
|------------|---------------------------------------------------------------------------------------|
| 10         | El mismo RFC o la misma CURP                                                          |
| 2 a 9      | Un punto por palabra igual, uno si no sobra ninguna y uno si la lista confirma el año |
| 0          | Nació en otro año                                                                     |

### Qué tan bien funciona

Medida el 29 de diciembre de 2026 contra OFAC y ONU, con 60,000 personas y 60,000 empresas publicadas por el SAT. Se repite con
`composer dev:measure`, que tarda menos de un minuto.

| Falsas alarmas por cada 1,000         |     |
|---------------------------------------|-----|
| Personas, con año de nacimiento o RFC | 0.6 |
| Personas, sólo con su nombre          | 6.8 |
| Empresas                              | 1.8 |

Por eso conviene dar siempre el RFC, la CURP o el año de nacimiento. Con nombres árabes o rusos hay más: de las 7,721 personas
listadas por OFAC, 58 de cada 1,000 se confunden con otra si sólo se usa el nombre. Y con 714 mexicanos sancionados por OFAC,
buscados con el nombre escrito de otra forma:

| Los encuentra                            |       |
|------------------------------------------|-------|
| Apellidos primero, o con acentos         | 100 % |
| Con un nombre de más o de menos          | 100 % |
| Sin el segundo apellido                  | 100 % |
| Con abreviaturas ("Ma.", "Hdez.")        | 100 % |
| Con otra ortografía ("Iolanda", "Migel") | 98 %  |
| Con una letra distinta                   | 93 %  |

Y a 99 % de 566 empresas mexicanas, con un plural de más o de menos. Las abreviaturas y la ortografía se miden con las formas que la
regla conoce: no encuentra todas las que existen.

No encuentra a quien cambió dos letras o más de una palabra (tampoco "Muhammad" por "Mohamed"), ni a quien sólo se conoce por su
apodo.

## Leer las listas del SAT

En estas listas todos traen RFC: se buscan por RFC, sin comparar nombres. **A quien no le pongas RFC no lo encuentra.**

```php
$found = $matcher->search(PublishedList::Article69B->reader()->read('listas/69-b.csv'));
foreach ($found as $key => $matches) {
    foreach ($matches as $match) { // un renglón por procedimiento: todos cuentan
        echo $key, ' ', $match->party->rfc, ' ', $match->party->situation, PHP_EOL;
    }
}
```

O lee la lista completa:

```php
foreach (PublishedList::Article69B->reader()->read('listas/69-b.csv') as $taxpayer) {
    // $taxpayer->since es la fecha de publicación de esa situación, primero la del DOF
    // $taxpayer->row tiene todas las columnas del renglón, por su encabezado
    echo $taxpayer->rfc, ' ', $taxpayer->name, ' ', $taxpayer->situation, PHP_EOL;
}
```

En el 69-B y el 69-B Bis puedes usar la situación sin comparar textos, y ver todas las fechas del procedimiento:

```php
use CumplimientoAbierto\ListasPublicasPld\Article69BSituation;

if (Article69BSituation::Definitive === $taxpayer->article69BSituation()) {
    foreach ($taxpayer->publications as $publication) {
        // 23/08/2018 DOF Definitivo
        echo $publication->date->format('d/m/Y'), ' ', $publication->medium->value, ' ', $publication->situation->value, PHP_EOL;
    }
}
```

Si el SAT escribe una situación nueva, `article69BSituation()` da `null` y `situation` conserva el texto.

- **Un RFC puede venir varias veces en la misma lista**, incluso con situaciones distintas: cada renglón es otro
  procedimiento. Si te quedas con el último, puedes perder un "Definitivo".
- **En el 69-B no todos son "Definitivo".** También vienen los que desvirtuaron o ganaron un juicio: revisa `situation`.
- **Hay renglones cuyo RFC no identifica a nadie**, y se omiten: el SAT oculta algunos con `XXXXXXXXXXXX`, y otros traen el
  genérico de extranjeros (`XEXX010101000`), que marcaría a cualquier extranjero.
- **El 69-B sale con retraso.** Cada corte se publica alrededor de mes y medio después.

Para saber cuántos renglones se omitieron y por qué, pregunta al terminar de leer:

```php
use CumplimientoAbierto\ListasPublicasPld\SkipReason;

$taxpayers = PublishedList::Article69B->reader()->read('listas/69-b.csv');
foreach ($taxpayers as $taxpayer) {
    // ...
}
$skipped = $taxpayers->getReturn();
echo $skipped[SkipReason::HiddenRfc->value] ?? 0, ' ocultos por orden judicial', PHP_EOL;
```

### Cuando el SAT mueve los archivos

En 2026 cambió las direcciones y dejó en línea las anteriores, con datos viejos y sin avisar. Compara con la página oficial
antes de descargar:

```php
use CumplimientoAbierto\ListasPublicasPld\SatPublicationPage;

$links = (new SatPublicationPage())->links();
$results = (new ListDownloader())->downloadAll(PublishedList::cases(), 'listas', $links);
```

**Si una lista del SAT no está en `$links`**, la página ya no la enlaza o le cambió el nombre al archivo, y se usa la dirección
conocida, que puede tener datos viejos. Búscala en la página y agrégala: `$links[PublishedList::NotLocated->value] = 'https://...'`.
Si no enlaza ninguna, `links()` lanza una excepción.

También la lanza, con la dirección, si una lista sólo está enlazada sin `https` o fuera de los dominios conocidos.
Comprueba que sea del SAT y agrega el dominio: `new SatPublicationPage(hosts: [...SatPublicationPage::HOSTS, 'nuevo.example'])`.

## Saber si una lista cambió

- `DownloadedList::$changed` dice si el contenido es distinto del de tu copia anterior, y `$hash` es su huella SHA-256.
- **La ONU genera su archivo cada noche**, aunque nada haya cambiado: la huella no cuenta esa fecha.
- El 69-B, el 69-B Bis y las de OFAC traen su fecha en `$updatedAt`. Para las demás del SAT usa `$modifiedAt`.

## Errores

Todas las excepciones extienden de `ListException`, y en todas tu copia anterior queda intacta:

- `DownloadException`: no se pudo descargar. Si dice `cURL error 60`, tu almacén de certificados es viejo: actualiza el
  `cacert.pem` de PHP. OFAC necesita uno de 2024 o posterior. **No apagues la verificación.**
- `UnreadableListException`: el archivo no es una lista de esa fuente, está cortado o dañado, o le falta una columna. No se nota si
  un CSV del SAT se cortó en su última columna o entre dos renglones, ni si la fuente publicó otra de sus listas en esa dirección.
- `ShrunkenListException`: la lista trae muchos menos registros que tu copia. Alguien tiene que revisar la fuente.

## Compatibilidad

| Versión | PHP                | Guzzle     | Symfony Console |
|---------|--------------------|------------|-----------------|
| 0.3.0   | 8.3, 8.4, 8.5, 8.6 | 7.10 u 8.3 | 7.4 u 8.0       |
| 0.2.0   | 8.3, 8.4, 8.5, 8.6 | 7.10 u 8.3 | -               |
| 0.1.0   | 8.2, 8.3, 8.4, 8.5 | 7.10 u 8.3 | -               |

Usamos [Versionado Semántico 2.0.0](docs/SEMVER.md).

## Aviso

Este proyecto no pertenece ni representa al SAT, a la OFAC ni a la ONU. Confirma en la fuente oficial antes de tomar una decisión
sobre alguien. Usarlo no sustituye tus obligaciones de prevención de lavado de dinero.

## Contribuciones

Son bienvenidas. Lee [CONTRIBUTING](CONTRIBUTING.md) y el [CHANGELOG](docs/CHANGELOG.md).

## Licencia

MIT. Consulta [LICENSE](LICENSE).

[build]: https://github.com/cumplimiento-abierto/listas-publicas-pld/actions/workflows/build.yml?query=branch:main
[packagist]: https://packagist.org/packages/cumplimiento-abierto/listas-publicas-pld
[badge-build]: https://img.shields.io/github/actions/workflow/status/cumplimiento-abierto/listas-publicas-pld/build.yml?branch=main&label=CI
[badge-version]: https://img.shields.io/packagist/v/cumplimiento-abierto/listas-publicas-pld?label=versi%C3%B3n
[badge-php]: https://img.shields.io/packagist/dependency-v/cumplimiento-abierto/listas-publicas-pld/php?label=PHP
[badge-license]: https://img.shields.io/packagist/l/cumplimiento-abierto/listas-publicas-pld?label=licencia
