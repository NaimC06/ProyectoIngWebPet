# Guía para exponer el Core analítico

## Recorrido oral de cinco minutos

1. **0:00–0:45 · Encabezado y origen.** Abra `/admin/core`. Señale DEMO y explique que son datos sintéticos para docencia, no clientes ni ventas reales. Despliegue «Origen de datos» para mostrar la semilla y los meses cerrados.
2. **0:45–1:30 · Resumen.** Explique clientes registrados y clientes únicos con plan vigente. Abra «¿Cómo se calcula?» y distinga personas, contratos y saldo disponible. Identifique las fechas del filtro de paseos.
3. **1:30–2:15 · Historia.** En «Tendencias históricas», muestre las tres series y abra una tabla. Los inicios de suscripción no son clientes nuevos ni cobros; los ciclos posteriores no forman parte del entrenamiento.
4. **2:15–3:10 · Pronósticos.** Muestre que 30/60/90 días son acumulados aproximados de una, dos y tres medias mensuales. Abra «¿Qué tan fiable es?» y compare el error contra la referencia del último valor previo. El rango ±20 % es sensibilidad, no confianza estadística.
5. **3:10–4:00 · Operación y riesgos.** Explique estados, denominador de cancelación y distribución de planes vigentes. Una alerta puede representar un grupo; la carga asignada no mide capacidad disponible. Enlace a Riesgos para revisar evidencia y umbrales.
6. **4:00–5:00 · Simulación y límites.** Compare Poisson teórico con la proporción de ensayos Monte Carlo que superan el mismo umbral hipotético. Explique la diferencia en puntos porcentuales y que la independencia y tasa constante son supuestos. Concluya que en REAL no se inventan proyecciones sin cobertura verificable.

## Conceptos en lenguaje sencillo

- **Media:** suma de valores mensuales dividida entre el número de meses conocidos.
- **Cancelación observada:** cancelados / (cancelados + completados), dentro del filtro. Si no hay cerrados, no se calcula.
- **Poisson:** cálculo de una probabilidad para contar eventos con tasa media constante e independencia; el umbral mostrado es hipotético.
- **Monte Carlo:** simulaciones reproducibles con semilla; se cuenta qué proporción supera el umbral. Sus percentiles describen los resultados simulados.
- **Backtest:** se reserva el último mes y se compara con la media de los anteriores y con el valor anterior. Es una sola prueba retrospectiva, no una garantía.
- **30/60/90 días:** aproximan uno/dos/tres meses y expresan cantidades acumuladas, no tres predicciones independientes ni el total futuro de clientes.
- **Sensibilidad ±20 %:** muestra qué pasaría si cambia la media; no es un intervalo de confianza.
- **Vigencia y saldo:** el contrato activo debe cubrir la fecha local; para usar paseos además debe quedar saldo.
- **Riesgo y probabilidad:** una alerta es una regla y puede representar un grupo; no es una probabilidad calibrada.
- **REAL y DEMO:** se separan las bases y se verifica la conexión efectiva y el manifiesto sintético. REAL sin historial fiable no produce proyecciones ficticias.

## Ejemplos de la DEMO al 14/12/2026

Son ejemplos de la base observada y cambian con la fecha, los datos y el filtro; el panel los obtiene del motor.

| Lo que muestra | Cómo se calcula | Cómo lo explico |
|---|---|---|
| 8 de 60 clientes vigentes: 13,3 % | Clientes únicos vigentes / clientes registrados × 100 | Ocho personas tienen al menos un plan vigente, no necesariamente ocho planes por persona. |
| 136 suscripciones: 120 históricas y 16 ciclos posteriores | Recuento total y clasificación por período de inicio | La foto vigente no suma automáticamente los ciclos programados. |
| 375 paseos; sin filtro, 39 cancelados y 336 completados | 39 / (39 + 336) = 10,4 % | Es una frecuencia de todos los registros válidos de esta demo. |
| 122 paseos: 110 completados y 12 cancelados, si un filtro produce ese conjunto | 12 / 122 = 9,8 % | El filtro de la observación original no quedó registrado; no se puede afirmar cuál fue. Hay varios rangos compatibles. Sin filtro, la misma base suma 375. |
| Media de 22,4 paseos; 90 días ≈ 67,2 | 336 completados / 15 meses; 22,4 × 3 | Es una expectativa aproximada acumulada, no una promesa de ejecución. |
| Poisson ≈ 25,0 %; Monte Carlo ≈ 26,6 % | Excesos sobre 25 paseos/mes hipotéticos | La diferencia es aproximadamente 1,6 puntos porcentuales; el cálculo teórico y los ensayos no tienen por qué coincidir exactamente. |

## Preguntas que podría hacer el profesor

1. **¿Por qué es un Core y no solo un dashboard?** Porque separa cálculos, reglas de riesgo, series y simulación de su presentación; Twig muestra los resultados.
2. **¿Qué hace `CoreEngine`?** Reúne datos de repositorios, construye indicadores y llama a los componentes estadísticos y de riesgo.
3. **¿Por qué usar una serie sintética?** Para enseñar con cobertura conocida y sin exponer clientes reales; no valida el comportamiento comercial de una empresa.
4. **¿Qué hace Doctrine?** Mapea entidades y consulta SQLite a través de repositorios; el motor opera sobre esos registros.
5. **¿Qué aporta MVC?** Separa modelos y acceso a datos, controladores HTTP y vistas; esta separación por sí sola no garantiza seguridad ni exactitud.
6. **¿En qué se diferencian Poisson y Monte Carlo?** Uno calcula una probabilidad teórica bajo supuestos; el otro estima una proporción mediante sorteos reproducibles.
7. **¿Qué significa 25 % frente a 26,6 %?** Son resultados teórico y simulado para el mismo umbral; difieren aproximadamente 1,6 puntos porcentuales, no 1,6 % relativo.
8. **¿Por qué 122 frente a 375?** Un rango de fechas puede seleccionar 122 de los 375 registros, pero no hay evidencia del filtro exacto usado en la observación original. El panel muestra el rango vigente.
9. **¿Cuánto histórico se requiere?** El pronóstico exige al menos seis meses completos consecutivos conocidos; REAL necesita además procedencia y cobertura verificables.
10. **¿Por qué ±20 % no es un intervalo de confianza?** Porque es una variación elegida para sensibilidad, sin estimar incertidumbre estadística ni cobertura.
11. **¿Cómo se protege SQLite?** DEMO y REAL se separan; se consulta el archivo SQLite abierto y se valida el manifiesto. Los respaldos para pruebas se crean con la API de SQLite y no sustituyen las bases originales.
12. **¿Cómo demostrar permisos y pruebas?** Sin sesión, `/admin/core` redirige a login; con administrador responde y con cliente devuelve 403. La suite comprueba también datos y rutas sobre copias aisladas.

## Arquitectura

`SQLite → Doctrine/repositorios → CoreEngine → Estadistica / Probabilidad / Riesgos / Pronostico / Simulacion → controlador → Twig`

El controlador entrega los resultados; el frontend representa cifras y gráficos, no ejecuta la simulación.

## Lista para presentar y publicar después

- Compruebe modo DEMO, banner sintético, fechas del filtro y acceso protegido por `ROLE_ADMIN`.
- Ejecute la suite con copias SQLite y revise que no se incluyan bases, claves ni datos privados en Git.
- Para un despliegue posterior, elija hosting compatible con PHP 8.4 y Symfony, configure variables de entorno y `APP_ENV=prod` / `APP_DEBUG=0`, HTTPS y gestión segura de secretos.
- Verifique que SQLite tenga almacenamiento persistente y respaldos consistentes, que la aplicación tenga permisos mínimos y que el administrador permanezca protegido.
- Publique una demo separada sin bases privadas solo después de validar el proveedor, la persistencia y la seguridad. GitHub aloja el código, no despliega la web automáticamente.
