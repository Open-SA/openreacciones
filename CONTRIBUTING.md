# Contribuir a este plugin de GLPI

<!-- TODO: completar con el nombre y descripción del plugin -->

## Configuración del entorno de desarrollo

El plugin tiene que estar dentro de un GLPI 11 real, en `plugins/<nombre>`: phpstan, psalm y los tests usan las clases del core desde `../../`.

```bash
composer install
composer run setup-dev
```

`setup-dev` establece `core.hooksPath` en `.git-hooks/` y hace ejecutable el hook de pre-commit.

Después, **instalar y activar el plugin en ese GLPI** (Configuración → Plugins). Sin eso los tests no corren: el bootstrap corta con *"Plugin ... is not active"*.

## Ramas

Seguimos [git flow](https://nvie.com/posts/a-successful-git-branching-model/) (`tools/create-plugin.sh` ya lo inicializa):

| Rama | Propósito |
|---|---|
| `master` | Releases estables (cada merge lleva un tag) |
| `develop` | Integración |
| `feature/*` | Cambios nuevos, salen de `develop` y vuelven por merge request |
| `release/*` | Preparación de una versión: acá, y solo acá, se sube el número de versión |
| `hotfix/*` | Correcciones urgentes sobre `master` |

<!-- TODO: ajustar si el proyecto usa otra estructura de ramas -->

## Checks

El pre-commit corre, en este orden, y corta en el primero que falla:

1. **phpcs** (PSR-12) sobre los archivos PHP en stage
2. **phpstan** (con las reglas de `phpstan-glpi` y de deprecaciones)
3. **php-cs-fixer** (`@PER-CS`) en modo `--dry-run`
4. **phpunit**, la suite completa (es lo más lento, por eso va último)

Si no hay archivos PHP en stage, se saltean los tres primeros, pero phpunit corre igual.

Para correrlos a mano:

```bash
vendor/bin/phpcs --standard=PSR12 --extensions=php --ignore=vendor/*,stubs/* .
vendor/bin/phpstan analyse
vendor/bin/php-cs-fixer fix          # sin --dry-run, corrige el formato
vendor/bin/psalm
vendor/bin/parallel-lint --exclude vendor .
vendor/bin/phpunit
```

psalm y parallel-lint no están en el pre-commit, pero sí en el pipeline de GitLab, junto con `composer audit` y SonarQube.

### Tests

`tests/Unit/PluginSetupTest.php` es un ejemplo comentado de cómo escribir tests y de para qué sirve cada tipo. La idea es trabajar con TDD: primero el test que falla, después el código que lo hace pasar y al final el refactor.

## Particularidades de GLPI 11

Cosas que cambiaron respecto de GLPI 10 y que conviene tener presentes:

- **Scripts en `public/`, `front/` y `ajax/`**: no usar `$SECURITY_STRATEGY` (tira excepción) ni `include '../../../inc/includes.php'` (ya no hace nada; el kernel está booteado cuando corre el script). Tampoco hace falta hacer `require` del `vendor/autoload.php` del plugin si ya lo carga `setup.php`.
- **Respuestas**: devolver una `Response` de Symfony (`return new JsonResponse(...)`) en lugar de `http_response_code()` + `echo` + `exit`. phpstan-glpi marca `exit` y `http_response_code` como error.
- **Firewall**: los scripts legacy de plugins requieren por defecto un usuario logueado. Para un endpoint que consume un sistema externo, registrar `Firewall::STRATEGY_NO_CHECK` y el path como stateless en `plugin_<nombre>_boot()` (no en `plugin_init_<nombre>()`: la sesión se abre entre uno y otro). Hay un ejemplo comentado en `setup.php`.
- **URLs**: lo que está en `public/` se sirve en `/plugins/<nombre>/...`, sin `/public`. Las URLs viejas con `/public` andan, pero registran una deprecación. `Plugin::getWebDir()` está deprecado.
- **Base de datos**:
  - `$DB->request()` recibe un solo array: `$DB->request(['FROM' => 'tabla', 'WHERE' => [...]])`. La firma vieja `request('tabla', [...])` funciona pero está deprecada, y phpstan no la detecta.
  - `doQueryOrDie()` está deprecado: usar `doQuery()`, que ya tira excepción si falla.
  - En el `CREATE TABLE`, usar `DBConnection::getDefaultCharset()`, `getDefaultCollation()` y `getDefaultPrimaryKeySignOption()`. Hay un ejemplo comentado en `hook.php`.
- **Install**: GLPI 11 llama a `plugin_<nombre>_install()` también al actualizar el plugin, así que tiene que ser idempotente.
- **Tests**: el bootstrap tiene que bootear el `Kernel` (ver `tests/bootstrap.php`); `inc/includes.php` ya no inicializa GLPI.

## Crear un release

1. `git flow release start X.Y.Z` desde `develop`.
2. Subir la versión en:
   - `setup.php`: la constante `PLUGIN_<NOMBRE>_VERSION`
   - `<nombre>.xml`: nuevo `<version>` arriba de todo, con la versión de GLPI compatible
   - `sonar-project.properties`: `sonar.projectVersion`
3. Actualizar el plugin en el GLPI local (Configuración → Plugins) y correr los tests.
4. `git flow release finish X.Y.Z` y pushear `master`, `develop` y el tag.

El tag dispara el pipeline de release: arma el zip con `vendor/` de producción (sin dependencias de desarrollo ni archivos de tooling), lo sube al Package Registry y crea la release en GitLab con el link de descarga.

## Para distribuidores

Si estás reempaquetando este plugin, instalá las dependencias sin ejecutar los lifecycle scripts:

```bash
composer install --no-dev --optimize-autoloader --no-scripts
```

---

# Contributing to this GLPI plugin

<!-- TODO: complete with the plugin name and description -->

## Development setup

The plugin must live inside a real GLPI 11 install, under `plugins/<name>`: phpstan, psalm and the tests load core classes from `../../`.

```bash
composer install
composer run setup-dev
```

`setup-dev` sets `core.hooksPath` to `.git-hooks/` and makes the pre-commit hook executable.

Then **install and activate the plugin in that GLPI** (Setup → Plugins). Otherwise the tests won't run: the bootstrap stops with *"Plugin ... is not active"*.

## Branches

We follow [git flow](https://nvie.com/posts/a-successful-git-branching-model/) (`tools/create-plugin.sh` already initializes it):

| Branch | Purpose |
|---|---|
| `master` | Stable releases (every merge is tagged) |
| `develop` | Integration |
| `feature/*` | New work, branched off `develop` and merged back via merge request |
| `release/*` | Release preparation: the version number is bumped here, and only here |
| `hotfix/*` | Urgent fixes on top of `master` |

<!-- TODO: adjust if the project uses a different branch structure -->

## Checks

The pre-commit hook runs, in this order, and stops at the first failure:

1. **phpcs** (PSR-12) on the staged PHP files
2. **phpstan** (with the `phpstan-glpi` and deprecation rules)
3. **php-cs-fixer** (`@PER-CS`) in `--dry-run` mode
4. **phpunit**, the whole suite (the slowest step, hence last)

If no PHP files are staged, the first three are skipped, but phpunit still runs.

To run them manually:

```bash
vendor/bin/phpcs --standard=PSR12 --extensions=php --ignore=vendor/*,stubs/* .
vendor/bin/phpstan analyse
vendor/bin/php-cs-fixer fix          # without --dry-run, fixes formatting
vendor/bin/psalm
vendor/bin/parallel-lint --exclude vendor .
vendor/bin/phpunit
```

psalm and parallel-lint are not in the pre-commit hook, but they run in the GitLab pipeline, along with `composer audit` and SonarQube.

### Tests

`tests/Unit/PluginSetupTest.php` is a commented example of how to write tests and what each kind is for. We aim to work with TDD: first a failing test, then the code that makes it pass, then refactor.

## GLPI 11 specifics

Things that changed from GLPI 10 and are worth keeping in mind:

- **Scripts in `public/`, `front/` and `ajax/`**: don't use `$SECURITY_STRATEGY` (it throws) or `include '../../../inc/includes.php'` (it no longer does anything; the kernel is already booted when the script runs). Requiring the plugin's `vendor/autoload.php` is unnecessary if `setup.php` already loads it.
- **Responses**: return a Symfony `Response` (`return new JsonResponse(...)`) instead of `http_response_code()` + `echo` + `exit`. phpstan-glpi reports `exit` and `http_response_code` as errors.
- **Firewall**: plugin legacy scripts require a logged-in user by default. For an endpoint consumed by an external system, register `Firewall::STRATEGY_NO_CHECK` and the path as stateless in `plugin_<name>_boot()` (not in `plugin_init_<name>()`: the session starts between the two). There's a commented example in `setup.php`.
- **URLs**: files in `public/` are served under `/plugins/<name>/...`, without `/public`. Old `/public` URLs still work but log a deprecation. `Plugin::getWebDir()` is deprecated.
- **Database**:
  - `$DB->request()` takes a single array: `$DB->request(['FROM' => 'table', 'WHERE' => [...]])`. The old `request('table', [...])` signature works but is deprecated, and phpstan doesn't catch it.
  - `doQueryOrDie()` is deprecated: use `doQuery()`, which already throws on failure.
  - In `CREATE TABLE`, use `DBConnection::getDefaultCharset()`, `getDefaultCollation()` and `getDefaultPrimaryKeySignOption()`. There's a commented example in `hook.php`.
- **Install**: GLPI 11 also calls `plugin_<name>_install()` when updating the plugin, so it must be idempotent.
- **Tests**: the bootstrap must boot the `Kernel` (see `tests/bootstrap.php`); `inc/includes.php` no longer initializes GLPI.

## Creating a release

1. `git flow release start X.Y.Z` from `develop`.
2. Bump the version in:
   - `setup.php`: the `PLUGIN_<NAME>_VERSION` constant
   - `<name>.xml`: a new `<version>` at the top, with the compatible GLPI version
   - `sonar-project.properties`: `sonar.projectVersion`
3. Update the plugin in the local GLPI (Setup → Plugins) and run the tests.
4. `git flow release finish X.Y.Z` and push `master`, `develop` and the tag.

The tag triggers the release pipeline: it builds the zip with production `vendor/` (no dev dependencies or tooling files), uploads it to the Package Registry and creates the GitLab release with the download link.

## For distributors

If you are repackaging this plugin, install dependencies without running lifecycle scripts:

```bash
composer install --no-dev --optimize-autoloader --no-scripts
```
