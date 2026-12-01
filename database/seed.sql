-- Perguntas padrão (documento "Avaliação Institucional", dez/2026).
-- Executado quando a tabela está vazia e pela migração avaliacao-institucional-2026-12.

INSERT INTO perguntas (texto, tipo, obrigatoria, ativa, ordem, aceita_nao_utilizei) VALUES
  ('Como você avalia o atendimento e acolhimento recebido na recepção?',                         'escala', TRUE,  TRUE, 1, TRUE),
  ('Como você avalia a atenção, respeito e acolhimento dos profissionais?',                      'escala', TRUE,  TRUE, 2, TRUE),
  ('Como você avalia a organização dos horários e o tempo de espera para os atendimentos?',      'escala', TRUE,  TRUE, 3, TRUE),
  ('Como você avalia a limpeza, organização e o conforto dos ambientes da instituição?',         'escala', TRUE,  TRUE, 4, TRUE),
  ('Como você avalia os atendimentos médicos, terapêuticos e educacionais oferecidos?',          'escala', TRUE,  TRUE, 5, TRUE),
  ('De modo geral, qual é a sua satisfação com a APAE?',                                         'escala', TRUE,  TRUE, 6, FALSE),
  ('Quer deixar um elogio, sugestão ou crítica?',                                                'texto',  FALSE, TRUE, 7, FALSE);
