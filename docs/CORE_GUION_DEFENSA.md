# Guion de defensa: cinco minutos

## 0:00–1:00 · Arquitectura y fuentes

Pet Concierge separa la administración MVC del Core analítico. Doctrine consulta SQLite; los repositorios entregan datos a `CoreEngine`, que aplica estadísticas, reglas de riesgo y series; el controlador protegido por ROLE_ADMIN pasa el resultado a Twig. REAL y DEMO usan bases distintas. DEMO contiene información sintética y no representa clientes ni ventas de una empresa.

## 1:00–2:00 · Histórico y foto actual

La demo tiene 15 meses completos cerrados y un manifiesto que identifica semilla, cobertura y procedencia. Las altas sintéticas están registradas en una tabla demo, no se inventan en REAL. El entrenamiento usa únicamente meses cerrados. Hay ocho renovaciones sintéticas para 12/12/2026–10/01/2027 y ocho continuaciones para los mismos clientes desde 11/01/2027 hasta 09/02/2027. El 01/02 queda cubierto; solo cuentan como vigentes durante sus propios intervalos y no alteran el histórico.

Una suscripción está vigente cuando está activa y la fecha local está entre inicio y fin, incluidos. Puede estar vigente con saldo agotado; para usar paseos necesita saldo positivo. Cada cliente se cuenta una sola vez, aunque tenga varias suscripciones.

## 2:00–3:00 · Pronóstico

El motor usa una media mensual cuando conoce al menos seis meses consecutivos completos. Reserva el último mes para calcular su error absoluto y lo compara con una referencia que usa el mes anterior. Después calcula la media completa. Los horizontes de 30, 60 y 90 días aproximan uno, dos y tres meses. El rango ±20 % es sensibilidad, no un intervalo de confianza ni una garantía.

## 3:00–4:00 · Probabilidad y riesgos

La frecuencia de cancelación divide cancelados entre paseos cerrados y presenta N. Poisson estima exceder un umbral bajo tasa constante e independencia. Monte Carlo repite sorteos con semilla fija y muestra media, percentiles simulados y excesos sobre una capacidad hipotética. Las reglas de riesgo señalan vencimientos, saldo bajo, falta de plan y datos inconsistentes; sus umbrales son académicos.

## 4:00–5:00 · Demostración y límites

Mostrar el banner sintético, los 15 meses, los inicios históricos y las renovaciones actuales. Comparar la foto de suscripciones con la distribución de planes y enseñar el error del pronóstico. El valor nominal suma precios actuales, no pagos. En REAL no se hacen pronósticos sin cobertura y fecha de alta confiables. Railway está fuera de servicio; la publicación web es una fase posterior.

## Tres ejercicios para explicar

1. **Cobertura de clientes:** en la foto sintética del 12/12/2026, 8 clientes únicos vigentes de 60 representan 8 / 60 × 100 = 13,33 %. La cifra depende de la fecha de corte.
2. **Validación:** para [1, 2, 3, 4, 5, 6], la media de entrenamiento de los cinco primeros es 3; el error absoluto contra 6 es 3. La referencia del último valor previo, 5, tiene error 1.
3. **Poisson:** con λ=1 evento por mes y umbral 0, P(X>0) = 1 − e⁻¹ ≈ 0,632. El resultado depende de la hipótesis de tasa constante e independencia.

## Diez preguntas rápidas

1. **¿Por qué hay dos bases?** Para no mezclar datos sintéticos con la base local REAL.
2. **¿De dónde sale una fecha de alta demo?** De `core_demo_altas`, poblada por el generador sintético.
3. **¿Un cliente con dos planes cuenta dos veces?** No; el KPI cuenta clientes únicos.
4. **¿Vigente significa que quedan paseos?** No; el saldo se comprueba por separado.
5. **¿Las renovaciones contaminan el entrenamiento?** No; ambos ciclos están fuera de los 15 meses cerrados de entrenamiento.
6. **¿Qué ocurre con un mes desconocido?** No se inventa cero; en DEMO solo se usa cero con cobertura marcada.
7. **¿Qué indica el error del pronóstico?** La distancia absoluta al último mes reservado para validación.
8. **¿La franja ±20 % es confianza estadística?** No, es un escenario de sensibilidad.
9. **¿La capacidad de 25 es real?** No; es un umbral hipotético para la simulación mensual.
10. **¿Valor nominal equivale a ingresos?** No; suma precios actuales y no registra cobros.
