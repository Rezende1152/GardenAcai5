GARDEN AÇAÍ — SISTEMA LOCAL

INSTALAÇÃO
1. Feche o Apache no XAMPP antes de substituir uma versão antiga.
2. Extraia esta pasta para C:\xampp\htdocs\GardenAcai-PHP
3. Inicie Apache no XAMPP (MySQL não é necessário).
4. Abra http://localhost/GardenAcai-PHP

REQUISITOS
- XAMPP com PHP 8+ e extensões PDO_SQLite e SQLite3 habilitadas.
- Permissão de escrita nas pastas data e backups.
- Banco criado automaticamente em data/garden.sqlite.

REGRAS IMPLEMENTADAS
- Abertura e fechamento de caixa, dinheiro inicial, sangria e suprimento.
- Caixa esperado = abertura + pagamentos em dinheiro de vendas concluídas + suprimentos - sangrias.
- Vendas de açaí nos tamanhos e preços informados, três bases, até 2 porções gratuitas e até 2 tipos diferentes de adicionais pagos, com repetição de porções.
- Cadastro/edição/ativação de produtos e adicionais e cadastro de categorias.
- Produtos comuns, carrinho, pagamentos divididos entre dinheiro, PIX, débito e crédito.
- Histórico, cancelamento com motivo, comprovante não fiscal e reimpressão.
- Relatórios básicos e backup manual/automático ao fechar caixa.

IMPORTANTE — ANTES DE USAR COM CLIENTES
Este é um sistema local feito sob medida e precisa ser testado no seu computador antes de uso comercial. Faça vendas de teste, confira pagamentos e fechamento, teste impressora e backups. Não é emissor fiscal e não gera NFC-e.
O pagamento em dinheiro aceita o valor efetivamente recebido em cédulas; o sistema calcula o troco automaticamente antes da finalização. A comanda da cozinha pode ser impressa antes do pagamento, sem concluir nem limpar o carrinho.
O leitor de código de barras pode digitar no campo de código, mas a busca/fluxo automático por leitura ainda não está integrado.
O banco e backups ficam no próprio computador; copie periodicamente a pasta backups para outro dispositivo.

ATUALIZAÇÃO VISUAL: tema roxo, aba Cardápio com itens de açaí e seção de crepes aguardando o cardápio. Impressão CSS ajustada para imprimir somente o comprovante em largura de bobina de 80 mm. Configure o papel no driver da impressora.

CATÁLOGO INICIAL: foram incluídos os produtos e preços da imagem enviada, separados nas categorias AÇAÍ, BEBIDAS, BUFFET, CREPES, PICOLÉS e SORVETES. O logo enviado foi aplicado no cabeçalho. Os produtos são inseridos automaticamente apenas se ainda não existirem no banco.
\nCREPES: ao selecionar um produto da categoria CREPES, escolha um dos cinco sabores informados antes de adicionar à venda. O sabor fica registrado nos detalhes do item e no comprovante.\n
ATUALIZAÇÃO DE VENDAS: primeiro escolha o produto nos quadrados. A montagem de açaí só aparece ao selecionar um item da categoria AÇAÍ; a escolha de sabor só aparece ao selecionar um crepe. Produtos simples entram direto no carrinho. Açaí na taça 350 ml usa o preço cadastrado de R$ 29,90.

ATUALIZAÇÃO: incluída impressão antecipada da comanda da cozinha, cálculo visual de valor restante e troco, botões de valores rápidos para dinheiro e comprovante/comanda com itens e adicionais em destaque.

ATUALIZAÇÃO DE LAYOUT E CREPES (13/12/2026)
- Tela de venda reorganizada em duas colunas: catálogo e montagem à esquerda; carrinho e pagamento à direita. Em telas estreitas, as colunas ficam empilhadas.
- Crepe suíço simples aceita 1 sabor; duplo exige 2; triplo exige 3. Os sabores são digitados livremente, permitindo combinações doces e salgadas.
- Crepe francês aceita uma descrição dos ingredientes na montagem (separados por vírgula).
- Comprovante térmico com hierarquia, espaçamento e fontes reforçados para facilitar a leitura.
