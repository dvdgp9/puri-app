-- Las listas de espera solo se usan en los centros que lo piden.
-- Un superadmin las activa o desactiva en «Editar centro».
ALTER TABLE centros ADD COLUMN listas_espera_activas TINYINT(1) NOT NULL DEFAULT 0;

-- Centros que las pidieron: Mallorca (arubia@ebone.es).
UPDATE centros SET listas_espera_activas = 1 WHERE id IN (23);
