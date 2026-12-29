# Contribuciones

Las contribuciones son bienvenidas como *Pull Request* o *Issue* en
<https://github.com/cumplimiento-abierto/listas-publicas-pld>.

- Una funcionalidad por rama y por *Pull Request*.
- Escribe pruebas para lo que agregues.
- **En las pruebas usa sólo personas y RFC inventados**, nunca datos reales de las listas.
- Si cambias la regla que compara nombres, vuelve a medir con `composer dev:measure` y actualiza las cifras del README.
- Si una fuente cambió su archivo, incluye su dirección y un ejemplo del formato nuevo.

## Proceso de construcción

```shell
# Instala las dependencias y las herramientas de desarrollo
composer update
composer dev:tools

# Corrige el estilo, lo verifica y corre las pruebas
composer dev:build

# Cambia a propósito la regla que compara y exige que las pruebas lo noten (necesita PCOV o Xdebug)
composer dev:mutation

# Lee archivos dañados al azar: sólo pueden leerse bien o lanzar una ListException
composer dev:robustness

# Lee listas inventadas de 300,000 registros con un límite de memoria, e informa el tiempo
composer dev:performance

# Mide con las listas reales las falsas alarmas y a cuántos encuentra (usa la red)
composer dev:measure

# Descarga las listas reales y comprueba que ninguna fuente cambió (usa la red)
composer dev:sources
```

`composer dev:tools` funciona igual en Windows, macOS y Linux, sin phive ni GnuPG: descarga las herramientas de
[tools/tools.json](tools/tools.json) y sólo las instala si su SHA-256 es el de esa lista. El CI usa las mismas.

Para actualizar una, cambia ahí su `url` y su `sha256`, que GitHub muestra junto a cada archivo de la versión, y vuelve a correr
`composer dev:tools`.

Las vulnerabilidades se reportan [en privado](SECURITY.md).
