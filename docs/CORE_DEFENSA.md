# Guía del Core analítico

## Recorrido y límites
SQLite → repositorios Doctrine → `src/Core/CoreEngine.php` → `AdminCoreController` → Twig. `/admin/core` exige `ROLE_ADMIN`; el filtro afecta los paseos, no el corte actual de suscripciones (zona America/Guayaquil). Los registros operativos pueden contener demostraciones y no constituyen una muestra representativa.

`CoreEngine` cuenta clientes únicos por ID. Una suscripción vigente tiene estado activa y fecha de inicio ≤ fecha de corte ≤ fecha de fin; los paseos disponibles son otra medida. Los planes vigentes se distribuyen por suscripción, no por cliente. El nominal histórico y vigente suma el precio actual de cada plan asignado; no hay historial de precios ni módulo de pagos, por lo que no son ingresos. Los precios son dólares decimales.

## Fórmulas y alertas
- `Statistics/Estadistica`: media = suma/N, mediana central y desviación poblacional = raíz de la media de diferencias cuadradas. N es el número de paseadores con paseos en el período.
- `Probability/Probabilidad`: frecuencia = cancelados o completados / paseos cerrados; sin N se muestra sin datos. Poisson usa P(X>k)=1−Σ(exp(−λ)λⁱ/i!) y supone tasa constante e independencia, con λ entre 0 y 100. No valida probabilidades futuras.
- `Risk/Riesgos`: vencimiento en siete días o menos; un paseo disponible o menos; cliente sin plan; relaciones, fechas, estado o uso incoherentes; cancelaciones >30 % con N≥5 paseos cerrados; carga >20 paseos en el período. Cada alerta muestra evidencia, fecha, umbral, nivel y acción. No son probabilidades de daño.
- `Forecast/Pronostico`: exige al menos seis meses ordenados y consecutivos con valores conocidos, incluso cero cuando esté comprobado. Reserva el último mes y calcula su error absoluto frente a la media de los meses previos; usa después toda la serie para la media. Los horizontes 30/60/90 aproximan uno/dos/tres meses. ±20 % es sensibilidad, no intervalo de confianza. Meses sin registros no se interpretan como cero.
- `Forecast/Demostracion`: seis meses ficticios fijos, separados de los registros observados. No se inventan fechas de alta de usuarios. Las proyecciones de altas no están disponibles por falta de historial fiable.
- `Simulation/Simulacion`: Poisson por producto de uniformes, semilla 42, entre 100 y 10.000 iteraciones. La media, percentiles 5 y 95 y proporción de excesos dependen de los supuestos; la capacidad mostrada es hipotética.

## Tres demostraciones
1. En `/admin/core`, comparar clientes únicos vigentes con el total y verificar el porcentaje: clientes vigentes / total × 100.
2. Comparar cancelaciones con paseos cerrados, mostrando N; la regla solo alerta si N≥5 y la frecuencia supera 30 %.
3. En DEMOSTRACIÓN, explicar que la media y el error absoluto usan una serie ficticia separada, y comparar Poisson teórica con Monte Carlo de semilla fija.

## Ejecución y pruebas aisladas en PowerShell
Iniciar localmente con `php -S 127.0.0.1:8000 -t public public/index.php`; iniciar sesión como administrador y abrir `http://127.0.0.1:8000/admin/core`.

La integración requiere una copia aislada de SQLite. Este ejemplo crea un archivo nuevo ignorado por Git mediante la API de respaldo, comprueba integridad y claves foráneas, y configura ambas variables en la sesión actual:

```powershell
$env:CORE_TEST_DB = Join-Path (Resolve-Path var).Path ("core_test_" + [guid]::NewGuid().ToString('N') + ".db")
py -c "import os,sqlite3; a=sqlite3.connect('file:var/data.db?mode=ro',uri=True); b=sqlite3.connect(os.environ['CORE_TEST_DB']); a.backup(b); assert b.execute('pragma integrity_check').fetchone()[0]=='ok'; assert not b.execute('pragma foreign_key_check').fetchall(); b.close(); a.close()"
$env:DATABASE_URL = 'sqlite:///' + ($env:CORE_TEST_DB.Replace('\','/'))
php tests/Core/verificar_base.php
if ($LASTEXITCODE -ne 0) { throw 'La base de pruebas no está aislada.' }
php vendor/bin/phpunit tests/Core --no-coverage
php bin/console lint:twig templates/admin
php bin/console lint:container
php bin/console debug:router app_admin_core
Remove-Item Env:CORE_TEST_DB, Env:DATABASE_URL
```

La prueba verifica que la ruta efectiva de Doctrine coincide con la copia y no es la base original antes de consultar. Si la verificación falla, no ejecutar pruebas de integración. Las cuentas y datos locales no se publican. Railway permanece fuera de servicio; no se desplegó.
