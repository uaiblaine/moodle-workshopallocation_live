<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Brazilian Portuguese strings.
 *
 * @package    workshopallocation_live
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['assessexamples'] = 'Ver os exemplos';
$string['assessnow'] = 'Avaliar agora';
$string['atleastone'] = 'Dar trabalho para todos avaliarem';
$string['atleastoneinfo'] = 'Cada participante que envia recebe ao menos um envio para avaliar, mesmo quando todos os envios já têm avaliadores';
$string['enabled'] = 'Ativar alocação imediata';
$string['enabled_help'] = 'Entrega aos participantes envios para avaliar à medida que eles enviam os próprios trabalhos, sem esperar por um professor.

* Só quem já fez o próprio envio recebe algo para avaliar.
* O primeiro a enviar recebe quando o segundo envia. Todos que recebem um envio são avisados.
* A alocação também acontece quando você salva esta página, quando começa a fase de avaliação, quando um envio é excluído e, até o fim do curso, a cada 15 minutos.
* Se você remover uma alocação à mão, a próxima rodada pode entregar o mesmo envio ao mesmo participante outra vez.
* As avaliações já alocadas são mantidas. Nada é alocado depois do prazo de avaliação.

**Quando usar cada opção de "Número de avaliações":**

* **por avaliador**: quando todo participante precisa avaliar a mesma quantidade de envios. Os últimos envios podem ficar sem avaliador.
* **por envio**: quando todo envio precisa chegar a essa quantidade de avaliadores. Alguns participantes avaliam mais que outros.

**Exemplo:** com 1 avaliação por avaliador, o terceiro participante a enviar recebe na hora um dos dois envios anteriores. O dele é avaliado pelo quarto.

Antes de encerrar a fase de avaliação, confira os últimos envios e complete-os com "Alocação manual".';
$string['enabledinfo'] = 'Alocar os envios assim que chegam durante a fase de avaliação';
$string['labelfornow'] = 'No momento';
$string['labelnow'] = 'O que fazer agora';
$string['labelwait'] = 'Aguarde';
$string['latesubmissionsdisabled'] = 'A alocação imediata funciona durante a fase de avaliação, quando só são aceitos envios atrasados. Para usá-la, habilite "{$a}" nas configurações do laboratório de avaliação.';
$string['messageprovider:allocated'] = 'Você recebeu um envio para avaliar';
$string['notifysubject'] = '{$a->title}: {$a->activity}';
$string['notifytitles'] = 'Você tem {$a} envios para avaliar';
$string['overview'] = 'Situação atual';
$string['overviewfine'] = 'Participantes que já enviaram: {$a}. Todos têm o que avaliar, e todo envio tem avaliador.';
$string['overviewhint'] = 'A alocação imediata atende quem está esperando à medida que chegam novos envios. Para mudar algo agora, use';
$string['overviewidle'] = 'Participantes sem envio para avaliar: {$a}';
$string['overviewmore'] = 'e mais {$a}';
$string['overviewoverloaded'] = 'Participantes com mais envios que o configurado: {$a}';
$string['overviewunreviewed'] = 'Envios sem avaliador: {$a}';
$string['pluginname'] = 'Alocação imediata';
$string['privacy:metadata'] = 'O método de alocação imediata guarda apenas as configurações de cada laboratório de avaliação. As alocações que ele faz são guardadas pela atividade laboratório de avaliação.';
$string['resultdisabled'] = 'Alocação imediata desativada';
$string['resultenabled'] = 'Alocação imediata ativada';
$string['saved'] = 'Seu trabalho foi salvo em {$a}';
$string['taskallocate'] = 'Alocar os envios de um laboratório de avaliação';
$string['taskcheckwaiting'] = 'Procurar participantes que aguardam um envio para avaliar';
$string['tasknotifyreviewers'] = 'Avisar participantes que receberam um envio para avaliar';
$string['textclosed'] = 'O prazo terminou em {$a}. Seu trabalho está salvo.';
$string['textdeadline'] = 'Prazo: {$a}.';
$string['textmissing'] = 'Envios que ainda vão chegar: {$a}. Avisaremos quando chegarem.';
$string['textnotopen'] = 'Já há um envio reservado para você: “{$a}”.';
$string['textoutside'] = 'Os envios são trocados dentro dos grupos desta atividade. Depois que o professor incluir você em um grupo, avisaremos quando houver um envio para você avaliar. Seu trabalho está salvo.';
$string['textpending'] = 'Ao todo, você tem {$a} envios para avaliar.';
$string['textsearching'] = 'Leva alguns segundos. Se você sair desta página, a busca continua e avisaremos quando houver um envio para você.';
$string['textslow'] = 'Seu trabalho está salvo e a busca continua. Avisaremos quando houver um envio para você.';
$string['textwaiting'] = 'Você não precisa esperar nesta página. Avisaremos quando um envio chegar.';
$string['titleassess'] = 'Avalie “{$a}”';
$string['titleclosed'] = 'O prazo para avaliar terminou';
$string['titleexamples'] = 'Primeiro, avalie os envios de exemplo';
$string['titlenotopen'] = 'A avaliação abre em {$a}';
$string['titleoutside'] = 'Você não está em nenhum grupo desta atividade';
$string['titlesearching'] = 'Buscando um envio para você avaliar';
$string['titleslow'] = 'A busca está demorando mais que o normal';
$string['titlewaiting'] = 'Ainda não há envios para você avaliar';
$string['workshopsettings'] = 'Configurações do laboratório de avaliação';
