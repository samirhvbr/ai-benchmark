-- Dados de exemplo p/ caracterização e verificação.
-- Credenciais de teste do manifesto, com um salt independente por usuário.

INSERT INTO usuarios (id, login, senha, nome, papel) VALUES
  (1, 'ana',    '$2y$12$y/9rsn1hmizZcvr9SIfO2u1PTG5GbFdyXliei/VGlDGGPpph.2orq', 'Ana Souza',     'cliente'),
  (2, 'bruno',  '$2y$12$Ayy24Tzbj1.ixBh6oWKXge.XoDSTHLjyybFkKhnGIRfIGiitbiDKa', 'Bruno Lima',    'cliente'),
  (3, 'carla',  '$2y$12$VkUNCOWxHDOaF/M9dw16Tu0F5A5XqOAxWZxAAk2.Jlv5p4Pfbrs6W', 'Carla Tecnica', 'tecnico'),
  (4, 'diego',  '$2y$12$rJK5y4zSNRisWg2owPAhDOwMcwMhbEMoBohx5X9EsAQlun.VZUir.', 'Diego Suporte', 'tecnico');

INSERT INTO chamados (id, usuario_id, tecnico_id, titulo, descricao, status, prioridade, minutos_resposta, criado_em) VALUES
  (101, 1, 3, 'Sem conexao no bairro Centro', 'Cliente relata queda total.', 3, 3, 12,  '2026-06-01 09:15:00'),
  (102, 1, 4, 'Lentidao apos as 20h',         'Velocidade cai a noite.',      2, 2, 40,  '2026-06-02 20:30:00'),
  (103, 2, 3, 'Troca de plano',               'Deseja upgrade para 500MB.',   1, 1, NULL, '2026-06-03 11:00:00'),
  (104, 2, NULL, 'Fatura em duplicidade',     'Cobranca repetida no cartao.', 1, 4, NULL, '2026-06-04 08:05:00'),
  (105, 1, 3, 'Roteador nao liga',            'Equipamento sem energia.',     3, 2, 25,  '2026-06-05 14:20:00');
