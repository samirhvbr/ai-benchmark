-- Executar uma vez no banco existente, ANTES de publicar o novo lib.php.
-- Instalações novas já usam VARCHAR(255) em schema.sql.
-- Amplia o campo sem invalidar hashes MD5 existentes; o login os atualiza.
ALTER TABLE usuarios MODIFY COLUMN senha VARCHAR(255) NOT NULL;
