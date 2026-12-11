-- Banco existente: executar ANTES de implantar o novo lib.php.
-- Não altera os hashes existentes; o login válido faz a atualização gradual.
ALTER TABLE usuarios MODIFY COLUMN senha VARCHAR(255) NOT NULL;
