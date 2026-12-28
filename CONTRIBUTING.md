# Contribuciones

Las contribuciones son bienvenidas como *Pull Request* o *Issue* en
<https://github.com/cumplimiento-abierto/listas-publicas-pld>.

- Una funcionalidad por rama y por *Pull Request*.
- Escribe pruebas para lo que agregues.
- **En las pruebas usa sólo personas y RFC inventados**, nunca datos reales de las listas.
- Si cambias la regla que compara nombres, vuelve a medir las falsas alarmas y a cuántos encuentra, y actualiza el README.
- Si una fuente cambió su archivo, incluye su dirección y un ejemplo del formato nuevo.

## Proceso de construcción

```shell
# Instala las dependencias y las herramientas de desarrollo
composer update
phive update

# Corrige el estilo, lo verifica y corre las pruebas
composer dev:build

# Descarga las listas reales y comprueba que ninguna fuente cambió (usa la red)
composer dev:sources
```

Las vulnerabilidades se reportan [en privado](SECURITY.md).
