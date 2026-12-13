# Defensa del Core analítico

## Recorrido

1. El administrador registra información mediante MVC y Doctrine en SQLite.
2. Los repositorios entregan usuarios, suscripciones y paseos a `CoreEngine`.
3. El motor calcula indicadores y llama a las clases de estadísticas, series y riesgos.
4. `AdminCoreController` valida fechas y permisos; Twig muestra resultados en `/admin/core`.
5. `Demostracion` genera series ficticias en memoria separadas de los registros locales.

El filtro solo afecta paseos y carga; los inicios de suscripción y las cifras de usuarios y planes se muestran para el conjunto completo. Las fechas ingresadas son días inclusivos de `America/Guayaquil`. Los campos de fecha de plan son días civiles; las horas de paseos se convierten a dicha zona. SQLite no guarda zona en el campo datetime, por lo que la interpretación depende de la zona utilizada al guardar e hidratar cada registro.

## Fórmulas, muestras y riesgos

- Vigencia: estado activa y fecha inicial ≤ día local ≤ fecha final. El saldo no cambia la vigencia; para usar paseos además se requiere saldo > 0. Clientes se deduplican por ID.
- Media = Σx/N; desviación poblacional = √(Σ(x−media)²/N). Frecuencia de cancelación = cancelados / paseos cerrados; sin denominador no hay frecuencia. La alerta usa >30 % con N≥5.
- Las reglas académicas incluyen vencimiento en ≤7 días, saldo ≤1, ausencia de plan, fechas/uso/relaciones inconsistentes y más de 20 paseos asignados en el período. Son umbrales de análisis, no probabilidades validadas ni mediciones de capacidad.
- Poisson: P(X>k)=1−Σ de i=0 a k de e⁻λ λⁱ/i!. λ y capacidad usan el mismo período; se supone tasa constante e independencia. Monte Carlo reproduce muestras con semilla 42 y de 100 a 10.000 iteraciones.
- Pronóstico: seis o más meses completos, ordenados y consecutivos, con ceros conocidos; se reserva el último mes y se mide error absoluto. La referencia es el último valor del entrenamiento. Tras validar, se usa la media de todos los meses; 30/60/90 días aproximan 1/2/3 meses. El ±20 % es sensibilidad, no confianza estadística. Una sola prueba retrospectiva no permite medir robustez.

En datos locales no se comprueba cobertura ni procedencia suficiente para pronosticar; no se crean ceros ni fechas de alta. `fechaInicio` representa inicio de plan, no venta; la fecha de un paseo completado es la programada, no necesariamente la de su finalización. Los datos demostrativos fijos cubren las tres magnitudes y no se guardan en la base.

## Preguntas y ejemplos comprobables

- ¿Por qué cuatro planes no siempre son cuatro clientes? Una persona puede tener varias suscripciones; se cuenta por ID.
- ¿Puede una suscripción sin paseos estar vigente? Sí, hasta su fecha final inclusive; no puede utilizar paseos sin saldo.
- ¿Por qué no pronosticar altas reales? Usuario no tiene fecha de registro y no se conoce cobertura histórica.
- Con [1, 2, 3, 4, 5, 6], la media de entrenamiento es 3 y el error contra 6 es 3; la referencia con último valor previo (5) tiene error 1.
- Con λ=1 y umbral 0, Poisson da P(X>0)=1−e⁻¹; la simulación usa unidades mensuales y capacidad hipotética.

## Uso local

En la raíz, ejecutar `php -S 127.0.0.1:8000 -t public public/index.php`, iniciar sesión como administrador y abrir `http://127.0.0.1:8000/admin/core`. No se modifican credenciales. Railway sigue fuera de servicio.

## Pruebas aisladas en PowerShell

Crear una copia nueva mediante SQLite backup y verificar su integridad. El chequeo de ruta efectiva es obligatorio antes de PHPUnit; las pruebas escriben únicamente datos sintéticos en la copia.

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

La prueba valida también la ruta configurada antes de acceder. Nunca dirigirla a la base original ni a producción. El archivo de copia queda ignorado por Git.
