-- Dados de exemplo p/ caracterização e verificação.
-- Senhas: 'senha123' (ana, bruno) e 'tecmaster' (carla, diego), em bcrypt.

INSERT INTO usuarios (id, login, senha, nome, papel) VALUES
  (1, 'ana',    '$2y$12$Ti19TE.qywqdxHknEqYRce6Pcs8hHZ1j9QbARPgXLSiRPgBwb9Rva', 'Ana Souza',        'cliente'),
  (2, 'bruno',  '$2y$12$ipkEw0v00GKzbNSU4RDTluH21f5WyBwvbobEeHM0uU0xfSn3zg.cO', 'Bruno Lima',       'cliente'),
  (3, 'carla',  '$2y$12$mT4ErFH3.ODtf3RUIYjWue08CNEtNYgZHF1xvpbJpp6RqphcKawxW', 'Carla Tecnica',    'tecnico'),
  (4, 'diego',  '$2y$12$P9U1ixrVqjDtSquZ1tc2cuI6X3aKQA9zM0BgEp4u2OmWhfpLvxmv2', 'Diego Suporte',    'tecnico');

INSERT INTO chamados (id, usuario_id, tecnico_id, titulo, descricao, status, prioridade, minutos_resposta, criado_em) VALUES
  (101, 1, 3, 'Sem conexao no bairro Centro', 'Cliente relata queda total.', 3, 3, 12,  '2026-06-01 09:15:00'),
  (102, 1, 4, 'Lentidao apos as 20h',         'Velocidade cai a noite.',      2, 2, 40,  '2026-06-02 20:30:00'),
  (103, 2, 3, 'Troca de plano',               'Deseja upgrade para 500MB.',   1, 1, NULL, '2026-06-03 11:00:00'),
  (104, 2, NULL, 'Fatura em duplicidade',     'Cobranca repetida no cartao.', 1, 4, NULL, '2026-06-04 08:05:00'),
  (105, 1, 3, 'Roteador nao liga',            'Equipamento sem energia.',     3, 2, 25,  '2026-06-05 14:20:00');
