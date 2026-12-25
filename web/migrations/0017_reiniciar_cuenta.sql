-- Petición de Jorge (2026-12-25): reiniciar la cuenta y empezar de cero.
-- career sube en 1 con cada reinicio. El programa de Windows la compara con la de su perfil de ETS2 y, si ha cambiado,
-- crea una partida nueva.
ALTER TABLE players ADD COLUMN career INT UNSIGNED NOT NULL DEFAULT 0;
