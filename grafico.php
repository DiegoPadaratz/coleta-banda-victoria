<?php
// Incluir os arquivos necessários do JPGraph
require_once './jpgraph/src/jpgraph.php';
require_once './jpgraph/src/jpgraph_line.php';
require_once './jpgraph/src/jpgraph_plotline.php';
require_once './jpgraph/src/jpgraph_date.php';

// Definir o fuso horário padrão para Fortaleza
date_default_timezone_set('America/Fortaleza');

// Headers para indicar que a saída é uma imagem PNG
header('Content-type: image/png');

// Endereço do Prometheus/Victoriametrics
$ip = '172.17.121.4';
$porta = '8428';

// Função para acessar o Prometheus/Victoriametrics
function consultaPrometheus($url) {
    // Credenciais para acesso ao Prometheus/Victoriametrics
    $usuario = 'ether';
    $senha = 'etherconsult';

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERPWD, "$usuario:$senha");                                                   // Mantenha se precisar de autenticação
    $res = curl_exec($ch);

    if (curl_errno($ch)) {
        error_log("cURL Error for $url: " . curl_error($ch));                                                   // Loga o erro
        curl_close($ch);
        return null;                                                                                                    // Retorna null em caso de erro no cURL
    }

    curl_close($ch);
    $decoded_res = json_decode($res, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log("JSON Decode Error for $url: " . json_last_error_msg() . " - Raw response: " . $res);         // Loga erro de JSON
        return null;                                                                                                    // Retorna null em caso de erro de JSON
    }
    return $decoded_res;
}

// Função para processar os dados para a escala 'datlin'
function processaDadosParaDatlin($dadosPrometheus, $divisor, $negativo = false) {
    $xData = [];
    $yData = [];
    if (isset($dadosPrometheus['data']['result'][0]['values'])) {
        foreach ($dadosPrometheus['data']['result'][0]['values'] as $v) {
            $xData[] = $v[0];                                                                                           // Timestamp (eixo X)
            $valor = floatval($v[1]) / $divisor;
            $yData[] = $negativo ? $valor * -1 : $valor;                                                                // Valor (eixo Y)
        }
    }
    return [$xData, $yData];
}

// Função para arredondar a escala yMin e yMax do gr�fico
function arredondarParaNivelSuperior($valorEntrada) {
    // Lista de valores permitidos para o arredondamento.
    $niveisPermitidos = [1, 2, 3, 4, 5, 10, 20, 30, 40, 50, 80, 100, 200, 300, 400, 500, 600, 700, 800, 900, 1000];

    // Itera sobre cada nível permitido
    foreach ($niveisPermitidos as $nivel) {
        // Se o nível atual for maior ou igual ao valor de entrada,
        // encontramos o valor correto para o arredondamento.
        if ($nivel >= $valorEntrada) {
            return $nivel;
        }
    }

    // Caso o valor de entrada seja maior que todos os níveis na lista
    // (ex: 600), retorna o valor máximo da lista para evitar erros no gr�fico.
    return end($niveisPermitidos);
}

// Parâmetros fixos de tempo
$start = time() - 86400;                                                                                                // 24 horas atrás
$end = time();                                                                                                          // agora
$step = 60;                                                                                                             // a cada 1 minuto

// Coleta o host
$instance = $_GET['instance'] ?? null;                                                                                  // Define a Instance para consulta
$interface = $_GET['interface'] ?? null;                                                                                // Define o ifName para consulta por ip
$description = $_GET['description'] ?? null;                                                                            // Define o ifAlias para consulta por descrição
$query_type = $_GET['query_type'] ?? null;                                                                              // Define o tipo da query (ex: irate, rate e etc.)
$speed = $_GET['speed'] ?? null;                                                                                        // Define a escala do gráfico (yMin e yMax)
$libre = $_GET['libre'] ?? null;                                                                                        // Faz o gráfico como no LibreNMS, com o valor yMin sendo o máximo valor negativo de output capturado

// Impede que seja feita uma requisição sem Instance ou com o envio do ifName e ifAlias ao mesmo tempo
if (!isset($instance) || isset($interface) && isset($description)) {
    $graph = new Graph(400, 200);
    $graph->SetScale('textlin');
    $graph->AddText(new Text('Erro: Parametros ausentes', 0.5, 0.5, 'center', 'center'));
    $graph->Stroke();
    exit;
}

// Lógica para query_type
if (isset($query_type)) {
    if (preg_match('/^(rate|irate|avg|sum)?(\d+[smhd])?$/', $query_type, $matches)) {
        $query_prefix = $matches[1];                                                                                    // rate, irate, avg, sum
        $range = $matches[2] ?? null;                                                                                   // 3m, 5m, 1h etc.

        // Query_type passando um ifName
        if (isset($interface)) {
            if ($query_prefix === 'rate') {
                if (isset($range)) {
                    $queryIn = "$query_prefix(ifHCInOctets{ifName=\"$interface\",instance=\"$instance\"}[$range])*8";
                    $queryOut = "$query_prefix(ifHCOutOctets{ifName=\"$interface\",instance=\"$instance\"}[$range])*8";
                } else {
                    $queryIn = "$query_prefix(ifHCInOctets{ifName=\"$interface\",instance=\"$instance\"}[3m])*8";
                    $queryOut = "$query_prefix(ifHCOutOctets{ifName=\"$interface\",instance=\"$instance\"}[3m])*8";
                }

            } else if ($query_prefix === 'irate') {
                $queryIn = "$query_prefix(ifHCInOctets{ifName=\"$interface\",instance=\"$instance\"})*8";
                $queryOut = "$query_prefix(ifHCOutOctets{ifName=\"$interface\",instance=\"$instance\"})*8";
            }else {
                $graph = new Graph(400, 200);
                $graph->SetScale('textlin');
                $graph->AddText(new Text('Erro: Parametros ausentes', 0.5, 0.5, 'center', 'center'));
                $graph->Stroke();
                exit;
            }

        // Query_type passando um ifAlias
        } else if (isset($description)) {
            if ($query_prefix === 'rate') {
                if (isset($range)) {
                    $queryIn = "$query_prefix(ifHCInOctets{ifAlias=\"$description\",instance=\"$instance\"}[$range])*8";
                    $queryOut = "$query_prefix(ifHCOutOctets{ifAlias=\"$description\",instance=\"$instance\"}[$range])*8";
                } else {
                    $queryIn = "$query_prefix(ifHCInOctets{ifAlias=\"$description\",instance=\"$instance\"}[3m])*8";
                    $queryOut = "$query_prefix(ifHCOutOctets{ifAlias=\"$description\",instance=\"$instance\"}[3m])*8";
                }

            } else if ($query_prefix === 'irate') {
                $queryIn = "$query_prefix(ifHCInOctets{ifAlias=\"$description\",instance=\"$instance\"})*8";
                $queryOut = "$query_prefix(ifHCOutOctets{ifAlias=\"$description\",instance=\"$instance\"})*8";
            } else {
                $graph = new Graph(400, 200);
                $graph->SetScale('textlin');
                $graph->AddText(new Text('Erro: Parametros ausentes', 0.5, 0.5, 'center', 'center'));
                $graph->Stroke();
                exit;
            }

        // Query_type passando apenas uma Instance
        } else {
            if ($query_prefix === 'rate') {
                if (isset($range)) {

                    $queryIn = "sum($query_prefix(ifHCInOctets{instance=\"$instance\"}[$range]))*8";
                    $queryOut = "sum($query_prefix(ifHCOutOctets{instance=\"$instance\"}[$range]))*8";
                } else {
                    $queryIn = "sum($query_prefix(ifHCInOctets{instance=\"$instance\"}[3m]))*8";
                    $queryOut = "sum($query_prefix(ifHCOutOctets{instance=\"$instance\"}[3m]))*8";
                }

            } else if ($query_prefix === 'irate') {
                $queryIn = "sum($query_prefix(ifHCInOctets{instance=\"$instance\"}))*8";
                $queryOut = "sum($query_prefix(ifHCOutOctets{instance=\"$instance\"}))*8";
            } else {
                $graph = new Graph(400, 200);
                $graph->SetScale('textlin');
                $graph->AddText(new Text('Erro: Parametros ausentes', 0.5, 0.5, 'center', 'center'));
                $graph->Stroke();
                exit;
            }
        }
    }

// Caso não for passada uma query_type
} else {
    // Se for passado um ifName
    if (isset($interface)) {
        // Prefixo para identificação de uma regex
        $regex_prefix = 'regex:';

        // Verifica se o valor da interface começa com "regex:"
        if (strpos($interface, $regex_prefix) === 0) {
            // Se começar, é tratado como uma regex
            $interface_regex = substr($interface, strlen($regex_prefix));

            $queryIn = "sum(rate(ifHCInOctets{ifName=~\"$interface_regex\",instance=\"$instance\"}[3m])*8)";
            $queryOut = "sum(rate(ifHCOutOctets{ifName=~\"$interface_regex\",instance=\"$instance\"}[3m])*8)";
        } else {
            $queryIn = "rate(ifHCInOctets{ifName=\"$interface\",instance=\"$instance\"}[3m])*8";
            $queryOut = "rate(ifHCOutOctets{ifName=\"$interface\",instance=\"$instance\"}[3m])*8";
        }

    // Se for passado um ifAlias
    } else if (isset($description)) {
        // Prefixo para identificação de uma regex
        $regex_prefix = 'regex:';

        // Verifica se o valor da interface come�a com "regex:"
        if (strpos($description, $regex_prefix) === 0) {
            // Se começar, é tratado como uma regex
            $description_regex = substr($description, strlen($regex_prefix));

            $queryIn = "sum(rate(ifHCInOctets{ifAlias=~\"$description_regex\",instance=\"$instance\"}[3m])*8)";
            $queryOut = "sum(rate(ifHCOutOctets{ifAlias=~\"$description_regex\",instance=\"$instance\"}[3m])*8)";
        } else {
            $queryIn = "rate(ifHCInOctets{ifAlias=~\"$description\",instance=\"$instance\"}[3m])*8";
            $queryOut = "rate(ifHCOutOctets{ifAlias=~\"$description\",instance=\"$instance\"}[3m])*8";
        }

    // Se for passado apenas uma Instance
    } else {
        $queryIn = "sum(rate(ifHCInOctets{instance=\"$instance\"}[3m]))*8";
        $queryOut = "sum(rate(ifHCOutOctets{instance=\"$instance\"}[3m]))*8";
    }
}

// URL usada como base
$baseUrl = "http://$ip:$porta/api/v1/query_range";

// Monta URLs completas
$urlIn  = $baseUrl . '?query=' . urlencode($queryIn) . "&start=$start&end=$end&step=$step";
$urlOut = $baseUrl . '?query=' . urlencode($queryOut) . "&start=$start&end=$end&step=$step";

// Coletar maiores bandas no período de 24h de todas as interfaces em caso de apenas uma Instance ser passada
if (!isset($interface) && !isset($description)) {
    $urlInMax = "http://$ip:$porta/api/v1/query?query=" . urlencode("sum(max_over_time(rate(ifHCInOctets{instance=\"$instance\"}[3m])[24h:]))*8");
    $urlOutMax = "http://$ip:$porta/api/v1/query?query=" . urlencode("sum(max_over_time(rate(ifHCOutOctets{instance=\"$instance\"}[3m])[24h:]))*8");

    $dadosInterfacesIn = consultaPrometheus($urlInMax);

// Caso for especificado uma interface ou descrição, pega o maior valor de Output com base no parâmetro
} else {
    if (isset($interface)) {
        $urlOutMax = "http://$ip:$porta/api/v1/query?query=" . urlencode("max_over_time(rate(ifHCOutOctets{ifName=\"$interface\",instance=\"$instance\"}[3m])[:24h:])*8");
    } else if (isset($description)) {
        $urlOutMax = "http://$ip:$porta/api/v1/query?query=" . urlencode("max_over_time(rate(ifHCOutOctets{ifAlias=\"$description\",instance=\"$instance\"}[3m])[:24h:])*8");

    // Caso não for passado nada, erro
    } else {
        $graph = new Graph(400, 200);
        $graph->SetScale('textlin');
        $graph->AddText(new Text('Sem dados disponiveis para este periodo.', 0.5, 0.5, 'center', 'center'));
        $graph->Stroke();
        exit;
    }
}

$dadosIn = consultaPrometheus($urlIn);
$dadosOut = consultaPrometheus($urlOut);
$dadosInterfaceOut = consultaPrometheus($urlOutMax);

$valoresIn = list($xIn, $yIn) = processaDadosParaDatlin($dadosIn, 1000000000);
$valoresOut = list($xOut, $yOut) = processaDadosParaDatlin($dadosOut, 1000000000, true);

// --- Início: Geração do Gráfico com JPGraph --- //

// Geração de imagem de "sem dados" se os arrays de dados estiverem vazios
if (empty($valoresIn) && empty($valoresOut)) {
    $graph = new Graph(400, 200);
    $graph->SetScale('textlin');
    $graph->AddText(new Text('Sem dados disponiveis para este periodo.', 0.5, 0.5, 'center', 'center'));
    $graph->Stroke();
    exit;
}

$graph = new Graph(593, 139);

// --- Cálculo e Definição dos Limites do Eixo Y ---

$velocidadeInCapacidadeGbps = 0.0;
if (isset($speed)) {
    // Se a velocidade foi passada manualmente via URL (?speed=10G), usa ela.
    preg_match('/\d+/', $speed, $matches);
    $numeric_speed = $matches[0];
    // Assume que a velocidade manual em G (Gigabits) já vem como Gbps
    $velocidadeInCapacidadeGbps = floatval($numeric_speed);
} else {
    $velocidadeInCapacidadeGbps = 10;
}

$velocidadeOutMaxDadosGbps = 0.0;
if (isset($dadosInterfaceOut['data']['result'][0]['value'][1])) {
    $val = $dadosInterfaceOut['data']['result'][0]['value'][1];
    if (is_numeric($val)) {
        $velocidadeOutMaxDadosGbps = floatval($val) / 1000000000;
    } else {
        error_log("Valor inesperado para velocidadeOutMaxDadosGbps: " . $val);
    }
}

if (!isset($interface) && !isset($description)) {
    $velocidadeInMaxDadosGbps = 0.0;
    if (isset($dadosInterfacesIn['data']['result'][0]['value'][1])) {
        $val = $dadosInterfacesIn['data']['result'][0]['value'][1];
        if (is_numeric($val)) {
            $velocidadeInMaxDadosGbps = floatval($val) / 1000000000;
        } else {
            error_log("Valor inesperado para velocidadeInMaxDadosGbps: " . $val);
        }
    }
}

// Define o teto para os dados
if (isset($speed)) {
    $yMax = $velocidadeInCapacidadeGbps;
} else {
    $velocidadeInArredondada = arredondarParaNivelSuperior($velocidadeInMaxDadosGbps);
    $yMax = $velocidadeInArredondada;
}

// Define o chão para os dados
if (isset($libre) && isset($interface) || isset($description) && $libre === 'yes') {
    $yMin = (-1 * $velocidadeOutMaxDadosGbps);
} else if (!isset($interface) && !isset($description)) {
    $velocidadeOutArredondada = arredondarParaNivelSuperior($velocidadeOutMaxDadosGbps);
    $yMin = (-1 * $velocidadeOutArredondada);
} else {
    $yMin = (-1 * $velocidadeInCapacidadeGbps);
}

$graph->SetScale('datlin', $yMin, $yMax, $start, $end);

// Ajustar margens
$graph->SetMargin(58, 16, 10, 30);                                                                                      // left, right, top, bottom - Aumentada a margem esquerda

$percentages = [100, 50, 0, -50, -100];
$tickPositions = [];

// Começa do valor máximo (capacidade da interface)
foreach ($percentages as $percent) {
    // Calcula a posi��o no eixo com base na porcentagem de $yMax
    $position = ($yMax * $percent) / 100;
    $tickPositions[] = $position;
}

// Definir o estilo do eixo Y
$graph->yaxis->SetTitle('Gbps', 'middle');
$graph->yaxis->SetLabelFormat('%dG');                                                                                   // Formato dos labels do eixo Y como n�meros inteiros (G)
$graph->yaxis->title->SetMargin(20);                                                                                    // Ajuste este valor (ex: 10, 15, 20)
$graph->yaxis->SetMajTickPositions($tickPositions);                                                                     // For�a os ticks principais


// Definir o estilo do eixo X
$tickPositions = [];
// Encontra o timestamp da meia-noite mais recente
$midnight = strtotime('today midnight', $end);

// Itera para tr�s de 4 em 4 horas a partir da meia-noite
for ($i = $midnight; $i >= $start; $i -= 3600 * 4) {
    $tickPositions[] = $i;
}

// Itera para frente de 4 em 4 horas a partir da meia-noite
for ($i = $midnight + 3600 * 4; $i <= $end; $i += 3600 * 4) {
    $tickPositions[] = $i;
}

// Remove duplicados e garante a ordem cronológica
sort($tickPositions);

$graph->xaxis->SetTickPositions($tickPositions);
$graph->xaxis->scale->SetDateFormat('H:i');
$graph->xaxis->SetLabelAngle(0);
$graph->xaxis->scale->ticks->Set(3600 * 4);                                                                             // Intervalo de 4h
$graph->xaxis->SetPos('min');

// Linhas verticais para melhor divisão dos horários
$graph->xgrid->Show(true);
$graph->xgrid->SetLineStyle('solid');
$graph->xgrid->SetColor('gray@0.4');

// Criar e adicionar as linhas do gráfico APENAS SE HOUVER DADOS
if (!empty($valoresIn)) {
    $lineplotIn = new LinePlot($yIn, $xIn);
    if (!isset($interface) && !isset($description)) {
        $lineplotIn->SetFillColor('#49A81E@0.3');                                                                       // 30% opacidade
    } else {
        $lineplotIn->SetFillColor('#BAD58B@0.3');                                                                       // 30% opacidade
    }
    $lineplotIn->SetWeight(1);
    $lineplotIn->mark->Hide();
    $graph->Add($lineplotIn);
}

if (!empty($valoresOut)) {
    $lineplotOut = new LinePlot($yOut, $xOut);
    if (!isset($interface) && !isset($description)) {
        $lineplotOut->SetFillColor('#3C003C@0.3');                                                                      // 30% opacidade
    } else {
        $lineplotOut->SetFillColor('#A4AAC4@0.3');                                                                      // 30% opacidade
    }
    $lineplotOut->SetWeight(1);
    $lineplotOut->mark->Hide();
    $graph->Add($lineplotOut);
}

// Configurar legenda (aparecerá apenas se houver plots adicionados)
if (!empty($valoresIn) || !empty($valoresOut)) {
    $graph->legend->SetPos(0.5, 0.95, 'center', 'bottom');
}

// Desenhar o gráfico
$graph->Stroke();
// --- Fim: Geração do Gráfico com JPGraph --- //