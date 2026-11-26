-- Plazas máximas de cada actividad (opcional). Se usan en el informe «Resumen de asistencia»
-- para calcular el % sobre plazas. NULL = sin indicar.
ALTER TABLE actividades ADD COLUMN plazas_max INT UNSIGNED NULL DEFAULT NULL AFTER grupo;
