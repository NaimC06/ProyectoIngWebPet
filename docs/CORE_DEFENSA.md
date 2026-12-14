# Defensa del Core analítico

## Modos y recorrido

1. MVC administra usuarios, perros, planes, suscripciones y paseos en SQLite mediante Doctrine.
2. En REAL se conserva la base original: no hay fecha de alta de usuario ni cobertura verificable para pronósticos.
3. En DEMO, `app:core:demo:crear` crea `var/core_demo.db` exclusivamente; aplica las tres migraciones existentes en una conexión nueva y añade tablas demo, sin migrar ni copiar la base original.
4. `OrigenDemo` verifica manifiesto y meses consecutivos cerrados; consulta tablas persistidas. `CoreEngine` calcula series y pronósticos, que el controlador entrega a Twig con un banner sintético.

En Windows se reprodujo un HTTP 500 con `CORE_DATA_MODE=demo`: el proceso web heredaba `DATABASE_URL`, pero Dotenv tomaba la configuración de `.env.local` porque la variable no aparecía en sus superglobales; la conexión abierta era `var/data.db`. El control de aislamiento detuvo la solicitud. `public/index.php` incorpora las dos variables heredadas antes de iniciar Symfony; `OrigenDemo` comprueba la ruta efectiva mediante `PRAGMA database_list`, no solo la ruta configurada. El archivo PHP debe empezar por `<?php`: un lint por sí solo no detecta código convertido en texto. `tests/Core/ServidorDemoTest.php` inicia un servidor HTTP separado, usa una copia SQLite y verifica login y dashboard; `DemoPersistenteTest` comprueba apertura y autoload. Véase el procedimiento de copias aisladas y pruebas al final de este documento.

`AccesoCoreTest` usa una copia aislada REAL y el kernel HTTP de pruebas para comprobar portada, login, redirección, acceso por roles y el aviso de pronósticos indisponibles. Esta prueba no sustituye la observación del arranque de un servidor HTTP independiente en el entorno de destino. El README describe el puerto configurable y el retorno a la configuración REAL local.

## Generador y trazabilidad

La semilla usa `Random\Engine\Mt19937`, los meses se calculan desde el primer día del mes actual en America/Guayaquil y solo se incluyen meses anteriores completos. Se generan cuatro clientes y perros por mes, cuatro paseadores, tres planes, ocho inicios de suscripción y entre 18 y 18+m paseos por mes; el azar elige clientes, paseadores, planes y cancelaciones. Los registros y roles son ficticios; el historial de altas se guarda en `core_demo_altas`. Los meses conocidos se guardan en `core_demo_meses`. `core_demo_meta` marca `synthetic`, versión, semilla, cobertura, fecha de creación y extremos; el motor comprueba la cobertura y las altas antes de atribuir ceros a meses sin eventos.

Una clave generada aleatoriamente se muestra una sola vez, o puede suministrarse mediante `CORE_DEMO_PASSWORD`; solo el hash llega a la base demo. Si los parámetros coinciden, repetir el comando conserva el conjunto; si cambian, se rechaza. No hay opción destructiva de recreación. Las contraseñas e identidades de la base REAL nunca se copian. El comando de recuperación de clave solo funciona con modo demo y `var/core_demo.db`.

## Foto actual y renovaciones

Con `CORE_DATA_MODE=demo` y la conexión exacta a `var/core_demo.db`, `app:core:demo:renovar --cantidad=8 --dry-run` valida sin modificar datos; sin `--dry-run` realiza un respaldo SQLite verificado antes de comenzar una transacción. Selecciona clientes distintos con perro y sin períodos solapados, inserta suscripciones de 30 días inclusivos y guarda su procedencia en `core_demo_renovaciones`. Si ya existen, valida y no duplica. Ante historial obsoleto, cantidad distinta o datos inconsistentes, se detiene. Los marcadores actuales se distinguen de los meses históricos y nunca se incorporan al entrenamiento.

En la ejecución de referencia del 12/12/2026 se conservaron 120 inicios históricos y 375 paseos y se añadieron ocho renovaciones actuales. Los indicadores del panel se calculan dinámicamente; las cifras son sintéticas y no son ingresos.

## Continuidad programada

Los ocho clientes del primer ciclo (12/12/2026–10/01/2027) tienen un segundo ciclo sintético de 30 días, del 11/01/2027 al 09/02/2027, inclusive. Así, el 01/02/2027 está cubierto. El segundo ciclo se guarda en `core_demo_renovaciones` con periodo `2027-01`; no se altera el primero ni el histórico. El estado persistido es `activa`, pero la vigencia y la disponibilidad solo empiezan en la fecha inicial. Para riesgos se trata como ciclo programado únicamente si ambos grupos marcados superan las comprobaciones de titulares, planes, fechas, saldos y ausencia de solapamiento; las inconsistencias no verificadas siguen generando alerta.

El comando exacto y su simulación están en el [README](../README.md#continuidad-hasta-febrero-de-2027). `--dry-run` no escribe; la ejecución verifica la ruta, respaldo, cobertura e integridad y usa `BEGIN IMMEDIATE`. Las fechas de corte de prueba son explícitas y no modifican el reloj del equipo. La demo conserva 120 históricas, ocho del primer ciclo y ocho continuaciones: 136 suscripciones, 60 clientes y 375 paseos sintéticos. Las cifras de vigencia se recalculan para el día consultado.

## Fuentes y fórmulas

El Core presenta tres líneas SVG con tablas alternativas para los meses sintéticos y barras de estados, planes y carga. Reportes aplica un período mensual a los paseos y conserva la foto actual de suscripciones; la frecuencia de cancelación es cancelados / (cancelados + completados). Riesgos agrupa las alertas de `CoreEngine` por código y nivel: el número representa alertas, no necesariamente personas. Los filtros no cambian las reglas; la carga no es capacidad. La sensibilidad de los pronósticos y los percentiles de simulación no son intervalos de confianza. Los componentes Twig `_analytics_*` y la hoja `core-analytics.css` funcionan sin bibliotecas gráficas ni recursos remotos.

- Clientes: altas registradas en la tabla demo. Inicios de suscripciones: `fecha_inicio`; no representan adquisiciones ni ventas. Servicios: paseos con estado completado agrupados por `fecha_hora` programada, no por finalización efectiva.
- Pronóstico: media mensual de al menos seis meses consecutivos y completos. Se reserva el último, se calcula su error absoluto frente a la media de los anteriores y frente al último valor previo. El valor base final usa toda la serie. 30/60/90 días aproximan 1/2/3 meses; ±20 % expresa sensibilidad, no confianza. Una única validación retrospectiva no prueba precisión.
- Frecuencia histórica: cancelados / (cancelados + completados), con N. Poisson: P(X>k)=1−Σ e⁻λ λⁱ/i!, tasa mensual constante e independencia. Monte Carlo con semilla 42 y 1.000 iteraciones calcula media, percentiles simulados y proporción de exceso sobre capacidad hipotética mensual 25; no es capacidad operativa medida.
- Vigencia: estado activa e inicio ≤ día local ≤ fin, independientemente del saldo. Riesgos académicos: vencimiento ≤7 días, saldo ≤1, ausencia de plan, incoherencias, cancelaciones >30 % con N≥5, carga asignada >20 en período.
- El filtro de paseo afecta indicadores operativos; las tres series demo se calculan sobre toda la cobertura del manifiesto para evitar tratar un período parcial como completo. El campo datetime SQLite no guarda zona; el generador usa horas de mediodía y la aplicación interpreta horas según la zona de PHP y Ecuador.

## Verificación y demostración de cinco minutos

1. Explicar que REAL y DEMO son bases separadas y que las proyecciones demo son sintéticas.
2. Mostrar el banner, semilla, 15 meses cerrados y la foto actual. Para 15 meses y semilla 42 el generador crea 60 clientes, 120 suscripciones históricas y 375 paseos; las renovaciones actuales se muestran aparte.
3. Mostrar series y comparar error del promedio con la referencia ingenua; la proyección no es una venta ni garantía.
4. Explicar Poisson y percentiles Monte Carlo como escenarios sobre capacidad hipotética.
5. Volver a REAL y mostrar que sigue indicando historial insuficiente.

Esta consulta local de solo lectura muestra meses y totales agregados sin mostrar usuarios:

```powershell
py -c "import sqlite3; c=sqlite3.connect('file:var/core_demo.db?mode=ro',uri=True); print('meses',c.execute('select count(*),min(mes),max(mes) from core_demo_meses').fetchone()); print('clientes',c.execute('select count(*) from core_demo_altas').fetchone()[0]); print('suscripciones',c.execute('select count(*) from suscripcion').fetchone()[0]); print('paseos',c.execute('select count(*) from paseo').fetchone()[0])"
```

## Ejecución

Seguir [README](../README.md#ejecución-local-en-windows) para crear el conjunto y seleccionar DEMO o REAL. Reiniciar siempre el servidor después de cambiar variables. El administrador demo se identifica con `admin@core-demo.test`; no se publican contraseñas. Railway sigue fuera de servicio.

## Pruebas aisladas en PowerShell

Crear tres copias mediante SQLite backup: la tercera se toma del respaldo demo previo a la extensión, necesario para probar el primer intento sin borrar datos. La copia REAL contiene información privada y permanece ignorada por Git; la copia DEMO contiene solo datos sintéticos. Las pruebas crean datos adicionales únicamente en copias y archivos de prueba separados.

```powershell
$env:CORE_TEST_DB = Join-Path (Resolve-Path var).Path ("core_test_" + [guid]::NewGuid().ToString('N') + ".db")
$env:CORE_TEST_DEMO_DB = Join-Path (Resolve-Path var).Path ("core_test_" + [guid]::NewGuid().ToString('N') + ".db")
$env:CORE_TEST_PREEXT_DB = Join-Path (Resolve-Path var).Path ("core_test_" + [guid]::NewGuid().ToString('N') + ".db")
$respaldoPre = Get-ChildItem var/respaldos_core/core_demo_antes_extension_*.db | Sort-Object LastWriteTime -Descending | Select-Object -First 1
if (-not $respaldoPre) { throw 'Falta el respaldo anterior a la extensión.' }
$env:CORE_PREEXT_SOURCE = $respaldoPre.FullName
@'
import os, sqlite3
pares = [('var/data.db', 'CORE_TEST_DB'), ('var/core_demo.db', 'CORE_TEST_DEMO_DB'), (os.environ['CORE_PREEXT_SOURCE'], 'CORE_TEST_PREEXT_DB')]
for origen, variable in pares:
    a = sqlite3.connect('file:' + origen.replace('\\', '/') + '?mode=ro', uri=True)
    b = sqlite3.connect(os.environ[variable])
    a.backup(b)
    assert b.execute('pragma integrity_check').fetchone()[0] == 'ok'
    assert not b.execute('pragma foreign_key_check').fetchall()
    a.close()
    b.close()
'@ | py -
if ($LASTEXITCODE -ne 0) { throw 'Falló la copia SQLite.' }
$env:DATABASE_URL = 'sqlite:///' + $env:CORE_TEST_DB.Replace('\','/')
Remove-Item Env:CORE_DATA_MODE -ErrorAction SilentlyContinue
php tests/Core/verificar_base.php
if ($LASTEXITCODE -ne 0) { throw 'La base de pruebas no está aislada.' }
php vendor/bin/phpunit tests/Core --no-coverage
php bin/console lint:twig templates/admin
php bin/console lint:container
php bin/console debug:router app_admin_core
Remove-Item Env:CORE_TEST_DB, Env:CORE_TEST_DEMO_DB, Env:CORE_TEST_PREEXT_DB, Env:CORE_PREEXT_SOURCE, Env:DATABASE_URL -ErrorAction SilentlyContinue
```

Si no existe la demo, créela antes. Las pruebas de acceso comprueban la ruta efectiva y rechazan apuntar a las bases originales; también verifican semilla, integridad y cambios de datos de prueba. No ejecutar fixtures ni semillas anteriores sobre la base REAL.
