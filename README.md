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
- DEMOSTRACIÓN SINTÉTICA: series ficticias independientes de clientes, suscripciones y paseos, rotuladas en el panel.

## Código

```text
src/Core/
├── CoreEngine.php                  Orquesta repositorios, KPIs y alertas
├── Statistics/Estadistica.php      Media, mediana y desviación poblacional
├── Risk/Riesgos.php                Umbrales y evidencia
├── Probability/Probabilidad.php    Frecuencias y Poisson
├── Forecast/SeriesTemporales.php   Conteos y cobertura de series
├── Forecast/Pronostico.php         Media mensual y validación retrospectiva
├── Forecast/Demostracion.php       Datos sintéticos separados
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

Los registros locales incluyen cuentas de demostración y pueden tener origen mixto. No hay cobertura histórica verificada ni fecha de alta de usuarios: los pronósticos observados permanecen no disponibles. Los inicios de suscripciones no implican venta cobrada ni adquisición de cliente. Los paseos completados se agrupan por fecha programada, no por una fecha comprobada de finalización. Los ejemplos sintéticos nunca se incorporan a SQLite ni a KPIs observados.

## Ejecución local en Windows

Requisitos: PHP con SQLite, Composer y dependencias del proyecto. PHPUnit 13 requiere PHP 8.4 o superior. Para preparar un entorno nuevo, instalar dependencias con `composer install`, configurar localmente `DATABASE_URL` con SQLite y aplicar las migraciones adecuadas a una base nueva. No sobrescribir una base existente.

```powershell
php -S 127.0.0.1:8000 -t public public/index.php
```

Abrir `http://127.0.0.1:8000`, iniciar sesión con una cuenta administradora existente y entrar en `/admin/core`. No se incluyen credenciales.

## Pruebas aisladas

Seguir los comandos de [pruebas aisladas](docs/CORE_DEFENSA.md#pruebas-aisladas-en-powershell): crean una copia con `sqlite3.backup`, verifican integridad y ruta efectiva antes de PHPUnit y no modifican la base original. También se comprueban PHP, Twig, contenedor y rutas.

## Requisitos académicos MVC

1. Validación de cédula ecuatoriana en el servidor mediante [CedulaEcuatoriana](src/Validator/CedulaEcuatoriana.php); comprueba estructura y dígito verificador, no certifica identidad.
2. Relación usuario–perro y selección de propietario mediante `EntityType` en [PerroType](src/Form/PerroType.php).
3. Arquitectura MVC, CRUD administrativo con rutas protegidas, Git y documentación. GitHub aloja el código; Railway está fuera de servicio.

## Limitaciones y trabajo futuro

La calidad y representatividad dependen de los registros y su procedencia. El sistema no guarda una fecha fiable de alta de clientes ni pagos, precios históricos, cobertura completa o capacidad real. Los umbrales son académicos. Antes de pronosticar datos reales se necesita trazabilidad de origen, cobertura temporal y validación con más períodos. No hay IA predictiva ni promesa de precisión.
