# Pet Concierge Core

Pet Concierge es una plataforma Symfony MVC para administrar paseos de mascotas y analizar clientes, suscripciones y demanda. El **Core analítico** transforma registros en indicadores, alertas, frecuencias y escenarios explicables; no asigna paseadores ni registra pagos.

**Estado:** implementación local disponible en este repositorio. Railway está fuera de servicio por el vencimiento del período de prueba; la antigua URL pública no está operativa. [Repositorio GitHub](https://github.com/NaimC06/ProyectoIngWebPet) · [Guía para defensa](docs/CORE_DEFENSA.md).

## Propósito y arquitectura

La administración captura datos de clientes, perros, planes, suscripciones y paseos. El Core ayuda a interpretar esos datos y señalar límites de calidad.

```text
MVC: formularios → validación → Doctrine → SQLite
Core: SQLite → repositorios → CoreEngine → controlador → Twig /admin/core
                                      ↘ estadísticas, riesgos, series y simulación
```

## Módulos analíticos

- Estadísticas: usuarios por rol, clientes únicos con plan vigente, distribución de planes y estados de paseos.
- Riesgos y calidad: vencimiento, saldo bajo, datos inconsistentes, clientes sin plan, cancelaciones y carga asignada.
- Frecuencias históricas: cancelaciones y completados sobre el número de paseos cerrados.
- Series: inicios registrados de suscripción y paseos completados por fecha programada; la fecha de alta de clientes no existe.
- Proyecciones: media mensual y validación retrospectiva sin fuga cuando se conoce una serie completa; no se imputan meses ausentes.
- Poisson y Monte Carlo: probabilidad de superar una capacidad hipotética, semilla reproducible y percentiles.
- DEMOSTRACIÓN SINTÉTICA: series calculadas a partir de registros ficticios persistidos en una SQLite independiente y rotuladas en el panel.

## Código

```text
src/Core/
├── CoreEngine.php                  Orquesta repositorios, KPIs y alertas
├── Statistics/Estadistica.php      Media, mediana y desviación poblacional
├── Risk/Riesgos.php                Umbrales y evidencia
├── Probability/Probabilidad.php    Frecuencias y Poisson
├── Forecast/SeriesTemporales.php   Conteos y cobertura de series
├── Forecast/Pronostico.php         Media mensual y validación retrospectiva
├── Forecast/Demostracion.php       Ejemplo fijo independiente no usado por el panel
├── Demo/GeneradorDemo.php          Precarga segura y reproducible
├── Demo/OrigenDemo.php             Verifica procedencia y consulta series
└── Simulation/Simulacion.php       Monte Carlo reproducible
```

[CoreEngine](src/Core/CoreEngine.php) · [Estadística](src/Core/Statistics/Estadistica.php) · [Riesgos](src/Core/Risk/Riesgos.php) · [Probabilidad](src/Core/Probability/Probabilidad.php) · [Series](src/Core/Forecast/SeriesTemporales.php) · [Pronóstico](src/Core/Forecast/Pronostico.php) · [Demostración](src/Core/Forecast/Demostracion.php) · [Simulación](src/Core/Simulation/Simulacion.php) · [Controlador](src/Controller/AdminCoreController.php) · [Vista](templates/admin/core.html.twig).

## Fórmulas y ejemplos reproducibles

| Método | Fórmula y variables | Ejemplo comprobado | Origen y límites |
|---|---|---|---|
| Media | Σx/N, N observaciones | [1, 2, 3, 4] → 2,5 | Conteos disponibles; no representa capacidad. |
| Frecuencia | eventos / N cerrados | 1 cancelación / 2 cerrados → 50 % | Histórica, no probabilidad futura calibrada. |
| Poisson | P(X>k)=1−Σᵢ₌₀ᵏ e⁻λ λⁱ/i! | λ=1, k=0 → 1−e⁻¹ | Tasa constante e independencia, misma unidad temporal. |
| Pronóstico | media mensual; 1, 2 y 3 meses | [1,2,3,4,5,6] → error retrospectivo 3 | Último mes reservado; seis meses completos. No promete precisión. |
| Monte Carlo | simulaciones Poisson, proporción X>capacidad | λ=5, capacidad 6, semilla 42 | Capacidad hipotética; percentiles simulados. |

El error del pronóstico es absoluto sobre un único mes reservado; se compara con el error de usar el último mes de entrenamiento. La variación compara el primer y el último mes y no se calcula cuando el primero es cero. Los 30/60/90 días aproximan uno/dos/tres meses; ±20 % es sensibilidad, no intervalo de confianza.

## Qué significan los indicadores

- **Vigente:** estado activa y fecha de inicio ≤ día de Ecuador ≤ fecha de fin, ambas inclusivas. **Disponible:** vigente y al menos un paseo disponible.
- **Cliente único:** cada cliente cuenta una vez, aunque tenga varias suscripciones. La distribución de planes cuenta suscripciones.
- **Valor nominal:** suma los precios actuales de los planes vinculados; no equivale a pagos, ingresos ni precios históricos.
- **Riesgo:** regla académica con evidencia y umbral, no una probabilidad calibrada. La carga mide paseos asignados, no capacidad disponible.
- **Frecuencia de cancelación:** cancelados / (cancelados + completados); se muestra N y se advierte sobre muestras pequeñas.

Los registros locales incluyen cuentas de demostración y pueden tener origen mixto. No hay cobertura histórica verificada ni fecha de alta de usuarios: los pronósticos observados permanecen no disponibles. Los inicios de suscripciones no implican venta cobrada ni adquisición de cliente. Los paseos completados se agrupan por fecha programada, no por una fecha comprobada de finalización. Los datos sintéticos se guardan exclusivamente en `var/core_demo.db`; no se incorporan a `var/data.db` ni a los indicadores del modo REAL.

## Modo REAL y modo DEMO

REAL es la configuración predeterminada y utiliza la base local existente; sus proyecciones se mantienen deshabilitadas si no hay cobertura y fechas fiables. DEMO usa `var/core_demo.db`, una base creada desde cero mediante las migraciones existentes, sin copiar usuarios, contraseñas ni datos reales. Su manifiesto indica `synthetic`, versión, semilla y cobertura; `core_demo_altas` registra las altas sintéticas de clientes y `core_demo_meses` los meses completos conocidos. Las series se calculan desde las tablas SQLite de la demo, con ceros solo en meses cubiertos. El panel muestra siempre el banner de datos sintéticos y rechaza mezclar modos.

## Ejecución local en Windows

Requisitos: PHP 8.4 con extensiones SQLite, Composer y dependencias instaladas. No aplicar migraciones a una base existente sin verificarla. Para crear o confirmar la demo de 15 meses cerrados:

```powershell
php bin/console app:core:demo:crear --meses=15 --seed=42
```

La primera ejecución genera una clave aleatoria para `admin@core-demo.test` y la muestra una sola vez; otra ejecución con los mismos parámetros no duplica datos. También puede definir `CORE_DEMO_PASSWORD` antes de crearla. Si la base existe con otra semilla, período o versión, el comando se detiene sin reemplazarla. No se incluye una opción para borrar o recrear la demo.

## Renovaciones sintéticas y foto actual

Las series usan únicamente los 15 meses cerrados del manifiesto. La foto de hoy incorpora renovaciones sintéticas trazadas en `core_demo_renovaciones`: son registros aparte, no entran a las series históricas. En la demo inicial de 15 meses hay 120 inicios históricos; la renovación controlada añade hasta ocho planes actuales, sin modificar los existentes. Son datos ficticios y el valor nominal no equivale a pagos.

Con el servidor detenido, seleccionar la base demo y verificar primero sin escribir:

```powershell
$env:DATABASE_URL = 'sqlite:///%kernel.project_dir%/var/core_demo.db'
$env:CORE_DATA_MODE = 'demo'
php bin/console app:core:demo:renovar --cantidad=8 --dry-run
php bin/console app:core:demo:renovar --cantidad=8
```

El segundo comando crea y comprueba un respaldo SQLite antes de escribir, selecciona clientes sin solapamientos y usa una transacción. Una repetición no duplica renovaciones. Si cambia el mes y la cobertura queda obsoleta, o si hay datos inconsistentes, se detiene para revisión; no modifica la base REAL. Para mostrar `/admin/core`, continuar con el servidor local indicado abajo. Los riesgos se calculan en [Riesgos.php](src/Core/Risk/Riesgos.php); los planes vigentes y el saldo disponible son indicadores distintos.

## Continuidad hasta febrero de 2027

Los mismos ocho clientes sintéticos tienen dos planes mensuales consecutivos: 12/12/2026–10/01/2027 y 11/01/2027–09/02/2027, ambos inclusive. El 01/02/2027 queda cubierto; el segundo plan termina el 09/02, no el 01/02. La foto vigente depende siempre del día de Ecuador y el saldo se calcula aparte. Hay 120 suscripciones históricas, 8 del primer ciclo y 8 de continuidad: 136 en total, con 60 clientes y 375 paseos sintéticos. Los 16 ciclos quedan fuera de los 15 meses de entrenamiento.

Con el servidor detenido y únicamente en la base DEMO:

```powershell
$env:DATABASE_URL = 'sqlite:///%kernel.project_dir%/var/core_demo.db'
$env:CORE_DATA_MODE = 'demo'
php bin/console app:core:demo:extender --hasta=2027-02-01 --cantidad=8 --dry-run
php bin/console app:core:demo:extender --hasta=2027-02-01 --cantidad=8
```

La simulación no escribe; la ejecución crea un respaldo SQLite verificado y usa una transacción. Una repetición valida los contratos y no inserta duplicados. La continuidad incompleta, solapada o con datos diferentes se rechaza. Las pruebas comprueban los días de corte sin cambiar el reloj del equipo. Los registros son sintéticos; el valor nominal no representa cobros.

Comprobar los planes y clientes vigentes el 01/02/2027 sin cambiar el reloj (resultado esperado: `(8, 8)`):

```powershell
py -c "import sqlite3; c=sqlite3.connect('file:var/core_demo.db?mode=ro',uri=True); q='select count(*),count(distinct usuario_id) from suscripcion where estado=? and fecha_inicio<=? and fecha_fin>=?'; print(c.execute(q,('activa','2027-02-01','2027-02-01')).fetchone())"
```

### Comprobación rápida local

Desde la raíz del proyecto, para entrar en modo DEMO en PowerShell (cambie el puerto si está ocupado):

```powershell
$demo = (Resolve-Path 'var/core_demo.db').Path.Replace('\','/')
$env:DATABASE_URL = 'sqlite:///' + $demo
$env:CORE_DATA_MODE = 'demo'
$puerto = 8000
php -S "127.0.0.1:$puerto" -t public public/index.php
```

Abrir `http://127.0.0.1:8000/` y `http://127.0.0.1:8000/admin/core` e iniciar sesión como `admin@core-demo.test`. La portada y el panel autenticado deben responder 200; sin sesión el panel redirige al login. Si se cambia el puerto, ajustar también las URL. En Windows, el proceso web puede heredar variables que no aparecen en `$_ENV` o `$_SERVER`: el arranque web incorpora `DATABASE_URL` y `CORE_DATA_MODE` desde el entorno antes de que Dotenv lea `.env.local`. La validación consulta `PRAGMA database_list` en la conexión abierta y exige un manifiesto sintético, además de rechazar la base real. Si aparece un 500 de aislamiento, detenga el servidor, compruebe ambas variables y arranque un proceso nuevo con el bloque anterior; no desactive la validación. Si se perdió la clave, detener el servidor y establecer una nueva solo en la base demo, sin mostrarla en el comando:

```powershell
$claveSegura = Read-Host 'Nueva clave demo (mínimo 12 caracteres)' -AsSecureString
$env:CORE_DEMO_PASSWORD = [System.Net.NetworkCredential]::new('', $claveSegura).Password
php bin/console app:core:demo:clave
Remove-Item Env:CORE_DEMO_PASSWORD
```

Para regresar a REAL, detener el servidor con Ctrl+C, limpiar las variables y reiniciarlo. Esto recupera la configuración local existente:

```powershell
Remove-Item Env:CORE_DATA_MODE, Env:DATABASE_URL -ErrorAction SilentlyContinue
php -S 127.0.0.1:8000 -t public public/index.php
```

## Comprobación y defensa

### Demo efímera en Render Free con Docker

El `Dockerfile` prepara PHP 8.4, Apache y los recursos de AssetMapper. En Render cree un **Web Service** con entorno **Docker** y plan Free. Configure en Environment, sin subir valores al repositorio:

- `APP_SECRET`: cadena aleatoria privada de al menos 32 caracteres.
- `CORE_DEMO_PASSWORD`: contraseña privada de al menos 12 caracteres para `admin@core-demo.test`.

El contenedor fija `APP_ENV=prod`, `APP_DEBUG=0`, `CORE_DATA_MODE=demo` y `DATABASE_URL=sqlite:////app/var/core_demo.db`; no apunte estas variables a la base local. Render asigna `PORT` automáticamente. El arranque genera la base sintética si no existe y verifica el manifiesto y la conexión; nunca copia la base local. Se crea el historial demo original, no las renovaciones locales específicas del 2026–2027. La clave solo se aplica al crear una demo nueva; cambiar la variable no modifica una demo existente.

**Esta demo no tiene persistencia en Render Free:** la base, los cambios, los archivos subidos y las sesiones se pierden al suspender o reiniciar el servicio. En el siguiente arranque se crea otra demo; no use información real. El servicio puede suspenderse tras 15 minutos sin tráfico y tardar en despertar. Consulte [las limitaciones de Render Free](https://render.com/docs/free).

Antes de exponerlo, revise los avisos de `composer audit --locked --no-dev` y actualice las dependencias afectadas con sus pruebas; confirme también HTTPS, cookies `Secure`, login y redirecciones en una instancia de prueba de Render. El contenedor confía solo en `X-Forwarded-Proto` de rangos privados explícitos; confirme que correspondan al proxy de entrada de su servicio antes de usarlo en público, y no habilite la confianza indiscriminada en `X-Forwarded-Host`. El contenedor exige cookies seguras; una prueba sobre HTTP local necesita un cliente de prueba que trate la cookie explícitamente. GitHub solo recibirá estos archivos cuando se haga commit y push; no suba SQLite, `.env.local` ni credenciales.

### Panel analítico

Para preparar una exposición de cinco minutos y repasar fórmulas, límites y preguntas frecuentes, consulte la [guía para exponer el Core](docs/CORE_EXPLICADO_PARA_EXPONER.md).

El menú administrativo reúne tres vistas: **Core analítico** muestra indicadores actuales, tendencias sintéticas verificadas, escenarios y operación; **Reportes** filtra paseos por mes; **Riesgos** presenta las alertas del mismo motor y permite filtrarlas por nivel y categoría. En Reportes los clientes con plan son una foto actual, no una cifra del mes seleccionado. La cancelación observada divide cancelados entre paseos cerrados; un denominador vacío se muestra como «Sin datos».

Las series DEMO excluyen los ciclos posteriores al historial cerrado. Los pronósticos son promedios mensuales y su sensibilidad ±20 % no es un intervalo de confianza; Poisson y Monte Carlo usan una capacidad hipotética, no medida. En REAL no se muestran proyecciones si no se puede verificar la cobertura. Los gráficos SVG y tablas alternativas se renderizan desde los valores del servidor sin CDN ni JavaScript adicional; los componentes están en `templates/admin/_analytics_*.html.twig` y sus estilos en `assets/styles/core-analytics.css`.

La [guía de defensa](docs/CORE_DEFENSA.md) explica el generador, la procedencia, las consultas para comprobar cifras y los pasos de una demostración de cinco minutos. Los inicios de planes no son ventas; la fecha de paseo completado es la fecha programada. Poisson, Monte Carlo y el umbral de capacidad son supuestos académicos, no predicciones validadas.

## Pruebas aisladas

Seguir los comandos de [pruebas aisladas](docs/CORE_DEFENSA.md#pruebas-aisladas-en-powershell). Se copian por SQLite backup la base REAL, la DEMO actual y el respaldo DEMO previo a la extensión a archivos de prueba ignorados por Git; el test verifica sus rutas y nunca escribe en las originales. Se comprueban también PHP, Twig, contenedor y rutas.

## Requisitos académicos MVC

1. Validación de cédula ecuatoriana en el servidor mediante [CedulaEcuatoriana](src/Validator/CedulaEcuatoriana.php); comprueba estructura y dígito verificador, no certifica identidad.
2. Relación usuario–perro y selección de propietario mediante `EntityType` en [PerroType](src/Form/PerroType.php).
3. Arquitectura MVC, CRUD administrativo con rutas protegidas, Git y documentación. GitHub aloja el código; Railway está fuera de servicio.

## Limitaciones y trabajo futuro

La calidad y representatividad dependen de los registros y su procedencia. El sistema no guarda una fecha fiable de alta de clientes ni pagos, precios históricos, cobertura completa o capacidad real. Los umbrales son académicos. Antes de pronosticar datos reales se necesita trazabilidad de origen, cobertura temporal y validación con más períodos. No hay IA predictiva ni promesa de precisión.

## Siguiente fase: publicación web

Antes de publicar: comprobar PHP 8.4 y extensiones requeridas, Composer y assets; configurar variables y secretos fuera del repositorio; usar HTTPS y verificar autenticación, roles y rutas; respaldar y usar almacenamiento persistente para SQLite (el disco efímero puede perder datos); aplicar migraciones solo a un entorno nuevo o con respaldo y plan revisado; mantener DEMO claramente separada de producción y comprobar lints y pruebas. Railway continúa offline por vencimiento del período de prueba; no se ha desplegado ni configurado DNS.

El [guion de defensa de cinco minutos](docs/CORE_GUION_DEFENSA.md) resume el recorrido y preguntas habituales.
