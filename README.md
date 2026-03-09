# Coleta de Banda — Victoria Metrics

Script PHP para geração de gráficos de tráfego de rede a partir de dados coletados pelo **VictoriaMetrics** (ou Prometheus), com renderização via **JPGraph**.

---

## 📋 Visão Geral

O `grafico.php` consulta métricas de interfaces de rede armazenadas no VictoriaMetrics e gera uma imagem PNG com o gráfico de banda (tráfego de entrada e saída), pronta para ser embutida em páginas de **Network Weathermap** ou qualquer outra aplicação web.

---

## 🔧 Requisitos

- PHP 7.4+
- Extensão **cURL** habilitada
- Biblioteca **JPGraph** (inclusa no repositório como `jpgraph.zip`)
- Acesso a uma instância do **VictoriaMetrics** ou **Prometheus**

---

## ⚙️ Configuração

Antes de utilizar, edite as seguintes variáveis no início do arquivo `grafico.php`:

```php
// Endereço do Prometheus/VictoriaMetrics
$ip   = 'SEU_IP_AQUI';
$porta = 'SUA_PORTA_AQUI';

// Credenciais (dentro da função consultaPrometheus)
$usuario = 'SEU_USUARIO';
$senha   = 'SUA_SENHA';
```

> **Fuso horário:** O script está configurado para `America/Fortaleza`. Altere conforme necessário em `date_default_timezone_set(...)`.

---

## 🚀 Instalação

1. Clone o repositório:
   ```bash
   git clone https://github.com/DiegoPadaratz/coleta-banda-victoria.git
   ```

2. Extraia o JPGraph:
   ```bash
   unzip jpgraph.zip -d ./jpgraph
   ```

3. Configure as variáveis de conexão no `grafico.php` conforme descrito acima.

4. Disponibilize os arquivos em um servidor web com suporte a PHP (ex: Apache, Nginx).

---

## 📊 Exemplos de Uso

A URL base para geração do gráfico segue o padrão:

```
http://<domínio-da-aplicação-weathermap>/grafico.php?<parâmetros>
```

### Parâmetros disponíveis

| Parâmetro     | Descrição                                                                 |
|---------------|---------------------------------------------------------------------------|
| `instance`    | IP do equipamento (ex: `10.41.1.4`)                                       |
| `interface`   | Nome da interface ou expressão regex para múltiplas interfaces            |
| `description` | Filtro por `ifAlias` usando expressão regex                               |
| `speed`       | Velocidade total do link (ex: `100G`, `200G`) usada para escala do gráfico|

---

### Consulta por equipamento (toda a banda do dispositivo)

Ao informar apenas o parâmetro `instance`, o script soma o tráfego de **todas as interfaces** do equipamento e exibe o resultado consolidado no gráfico:

```
http://<domínio>/grafico.php?instance=10.41.1.2
```

> 💡 Útil para ter uma visão geral da banda total que está passando pelo equipamento, sem filtrar por interface específica.

---

### Consulta simples (uma porta)

```
http://<domínio>/grafico.php?instance=10.41.1.4&interface=100GE1/0/0&speed=100G
```

---

### Consulta composta (mais de uma porta)

Use `regex:` seguido de uma expressão regular separando os valores com `|`:

```
http://<domínio>/grafico.php?instance=10.41.1.4&interface=regex:100GE0/0/3|100GE0/0/4&speed=200G
```

> 💡 Neste caso, o tráfego das duas interfaces é **somado** para exibição no gráfico, e a velocidade `speed` deve refletir a soma total dos links.

---

### Consulta com ifAlias (description)

Utilize o parâmetro `description` com `regex:` para filtrar por alias de interface:

```
http://<domínio>/grafico.php?instance=10.41.1.4&description=regex:GOOGLE-GGC-.*|META-FNA-.*|NETFLIX-OCA-.*&speed=100G
```

> 💡 Útil para agrupar múltiplas interfaces com base no nome lógico configurado no equipamento (`ifAlias`).

---

## 🗂️ Estrutura do Projeto

```
coleta-banda-victoria/
├── grafico.php       # Script principal de geração de gráficos
├── jpgraph.zip       # Biblioteca JPGraph (extrair antes de usar)
└── README.md         # Este arquivo
```

---

## 📝 Observações

- O gráfico é retornado diretamente como uma imagem `image/png`, podendo ser referenciado via tag `<img>` em páginas HTML ou em ferramentas de Weathermap.
- A escala do eixo Y é calculada automaticamente com base nos valores coletados e arredondada para níveis legíveis.
- Em caso de erro na consulta ao VictoriaMetrics (falha de rede, credenciais inválidas, resposta JSON inválida), o erro é registrado no log do servidor.

---

## 📄 Licença

Este projeto não possui licença definida. Consulte o responsável pelo repositório para mais informações.