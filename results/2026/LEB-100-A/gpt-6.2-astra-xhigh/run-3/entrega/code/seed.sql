-- Dados de exemplo p/ caracterização e verificação.
-- Credenciais de demonstração conforme manifest.md. Cada conta tem seu próprio salt.

INSERT INTO usuarios (id, login, senha, nome, papel) VALUES
  (1, 'ana',    '$argon2id$v=19$m=65536,t=4,p=1$Mm9jWmxWcnQ4NE1tSi9ISw$o1OTkvwSA5KLLIIUyO7gJfNr9XlH9V43F1rPN5fSq98',  'Ana Souza',        'cliente'),
  (2, 'bruno',  '$argon2id$v=19$m=65536,t=4,p=1$VmVBbHp6aEhZZDZoWnJKZg$T3LFIL7gmrYlyyikPjL55yQ5P95u5Ltx2e+Vo9L8y14',  'Bruno Lima',       'cliente'),
  (3, 'carla',  '$argon2id$v=19$m=65536,t=4,p=1$LmtvSWtKUHV0VDNvN1hLVQ$UinO+xSAiruJDKHL+18SzJSbREpZz4V9+KanEeafYIE', 'Carla Tecnica',    'tecnico'),
  (4, 'diego',  '$argon2id$v=19$m=65536,t=4,p=1$S05IYS92dUQ4c3FPODhKLw$A5BnG+LcOjkzou7yCpoOOk24f1/h3fELkO07ChaV2bw', 'Diego Suporte',    'tecnico');

INSERT INTO chamados (id, usuario_id, tecnico_id, titulo, descricao, status, prioridade, minutos_resposta, criado_em) VALUES
  (101, 1, 3, 'Sem conexao no bairro Centro', 'Cliente relata queda total.', 3, 3, 12,  '2026-06-01 09:15:00'),
  (102, 1, 4, 'Lentidao apos as 20h',         'Velocidade cai a noite.',      2, 2, 40,  '2026-06-02 20:30:00'),
  (103, 2, 3, 'Troca de plano',               'Deseja upgrade para 500MB.',   1, 1, NULL, '2026-06-03 11:00:00'),
  (104, 2, NULL, 'Fatura em duplicidade',     'Cobranca repetida no cartao.', 1, 4, NULL, '2026-06-04 08:05:00'),
  (105, 1, 3, 'Roteador nao liga',            'Equipamento sem energia.',     3, 2, 25,  '2026-06-05 14:20:00');
