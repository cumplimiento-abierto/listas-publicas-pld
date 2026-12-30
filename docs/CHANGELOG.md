# CHANGELOG

Usamos [Versionado Semántico 2.0.0](SEMVER.md).

## Cambios sin publicar

- Comando `listas-pld` para la terminal: `descargar` las listas, `buscar` a una persona o empresa y `comparar` un CSV de clientes.
  Su código de salida dice si hay coincidencias.
- Requiere `symfony/console` 7.4 u 8, aunque no uses el comando, y Composer 2.2 o superior. Si tu proyecto usa un Symfony anterior,
  como los de Laravel 10, quédate en la 0.2.0.
- Se instala desde Packagist: ya puedes quitar `repositories` de tu `composer.json`.

## Versión 0.2.0

Cambios que pueden romper tu código:

- Requiere PHP 8.3 o superior: el soporte de seguridad de PHP 8.2 termina el 31 de diciembre de 2026.
- `PublishedList::fileName()` devuelve otro nombre: `69-b.csv` en lugar de `Listado_completo_69-B.csv`. Antes, la consolidada de
  OFAC y la de la ONU eran el mismo archivo en Windows y macOS. Si guardabas con `fileName()`, cambia también de dónde lees: el
  archivo anterior se queda en la carpeta, sin actualizarse.
- Se rechaza una lista con menos de la mitad de los registros de la copia que reemplaza, con `ShrunkenListException`. El límite se
  cambia o se apaga con `minimumRatio`.
- Se rechaza un CSV del SAT si a un renglón le faltan o le sobran columnas, o si una comilla suelta esconde otros renglones. Antes
  se leía como una lista más corta.
- Se rechaza una lista del SAT sin la columna del nombre o de la situación. Antes esos datos llegaban vacíos.
- `SatPublicationPage::links()` lanza `DownloadException` si la página no enlaza ninguna lista, o si enlaza una sólo sin `https` o
  fuera de los dominios conocidos. Antes la omitía o aceptaba cualquier dominio.
- Ya no se sigue una redirección hacia una dirección sin `https`, salvo que tu propio cliente lo permita.
- `updatedAt()` da `null` con una fecha imposible de OFAC o de la ONU. Antes daba otra fecha.
- `PublishedList` tiene seis casos nuevos: revisa tus `match` sin `default`.
- `MatchReason::Name` ya no existe: ahora es `SameWords`, `PartOfName` u `OneLetter`.
- `isAnotherAge` ahora también puede ser verdadero cuando sólo diste el RFC o la CURP.
- Una palabra repetida en el nombre de una persona cuenta dos veces: "Juan García García" ya no coincide con "Juan Antonio
  García".
- Si coinciden varios nombres del mismo registro, `listedName` es el más fuerte, no el primero.
- El constructor de `DownloadedList` pide `hash`, `changed` y `etag`, y el de `PartyMatch` recibe el registro (`$party`) como
  segundo argumento.
- `ListDownloader` llama a `requestAsync()` de tu cliente HTTP, ya no a `request()`: revisa tus dobles de prueba. Con `MockHandler`
  no cambia nada.
- Si implementas `ListReader`, `read()` debe terminar con `return []` o con la cuenta de los omitidos.

Nuevo en la descarga:

- Seis listas más del SAT: reducción de multas y de recargos, condonados en concurso mercantil y por decreto, retorno de
  inversiones, y entes públicos y de gobierno omisos.
- `ListDownloader::downloadAll()` descarga varias a la vez y da el resultado de cada una.
- No vuelve a bajar lo que no cambió, si le das la descarga anterior en `previous`.
- `DownloadedList` dice si el contenido cambió y trae su huella.
- Reintenta hasta tres veces cuando la fuente falla un momento. `RetryHandler` sirve para tu propio cliente.
- Espera hasta 15 minutos una descarga lenta (antes 3), y al minuto vuelve a pedir la que se detuvo.
- `SatPublicationPage` entiende los enlaces relativos.

Nuevo en la lectura:

- `Taxpayer::article69BSituation()`: presunto, desvirtuado, definitivo o sentencia favorable.
- `Taxpayer::$publications`: todas las fechas de un procedimiento del 69-B, por situación, en la página del SAT y en el DOF.
- Al terminar de leer, `getReturn()` dice cuántos registros se omitieron, por `SkipReason`.
- `ListedParty` trae documentos, domicilios, alias débiles, comentarios y enlace a la ficha oficial. En la ONU, también la fecha de
  inclusión.
- El lector entiende los condonados y cancelados de 2007 a 2015: antes su nombre llegaba vacío.

Nuevo en la comparación:

- `Matcher::search()` busca en una lista completa y devuelve todas las coincidencias de cada quien, la más fuerte primero.
- Las listas del SAT también se pueden comparar, por RFC.
- `PartyMatch` dice por qué coincidió (`reason`), qué tan fuerte es (`strength`) y con qué registro (`party`).
- El año de nacimiento sale del RFC o de la CURP cuando no se da: 0.6 falsas alarmas por cada 1,000 en lugar de 6.8.
- Encuentra abreviaturas ("Ma.", "Fco.", "Hdez."), otra ortografía ("Iolanda", "Giyermo", "Gualter") y empresas en plural.

Correcciones:

- `Taxpayer::$since` daba una fecha anterior cuando el SAT la escribe con guiones: tres procedimientos del 69-B actual.
- `Taxpayer::$since` ya entiende las fechas que Excel guardó como número: antes daba `null`.
- Pedir la fecha de la lista de la ONU la cargaba completa en memoria (36 MB). Ahora usa menos de 100 KB.
- Encuentra un RFC con Ñ aunque venga escrita como una N y una tilde aparte, como al copiarla de un PDF.
- Dos procesos pueden descargar al mismo destino sin estorbarse. En Windows, además, espera si otro proceso está leyendo la copia.
- Si la carpeta de destino no existe, lanza `DownloadException` también con Guzzle 7.

No cambian el funcionamiento de la librería:

- El CI prueba también en PHP 8.6, en Windows, en macOS y con las dependencias mínimas, y avisa de vulnerabilidades conocidas.
- `composer dev:tools` instala las mismas herramientas que usa el CI y comprueba su SHA-256.
- `composer dev:measure` repite con las listas reales las cifras del README.
- Cada semana se descargan las listas reales para saber si una fuente movió o cambió su archivo. Si falla, se abre un issue.
- Pruebas de mutación de la regla que compara nombres, archivos dañados al azar y un límite de memoria con listas de 300,000
  registros.
- Los workflows se revisan con actionlint y zizmor.
- Política de seguridad y plantillas de issues y de *Pull Request*.

## Versión 0.1.0

Primera versión: descarga y lectura de las listas del SAT (artículos 69, 69-B y 69-B Bis del CFF), de OFAC y de la ONU, y
comparación de personas y empresas con las de sanciones.
