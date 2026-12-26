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
 * Catalan strings.
 *
 * @package    workshopallocation_live
 * @copyright  2014-2025 Albert Gasset <albertgasset@fsfe.org>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['assessexamples'] = 'Mostra els exemples';
$string['assessnow'] = 'Avalua ara';
$string['atleastone'] = 'Dona feina a tothom';
$string['atleastoneinfo'] = 'Cada participant que fa la seva tramesa en rep almenys una per avaluar, encara que totes tinguin ja els seus revisors';
$string['enabled'] = 'Activa l\'assignació viva';
$string['enabled_help'] = 'Dona trameses per avaluar als participants a mesura que fan la seva, sense haver d\'esperar el professorat.

* Només qui ja ha fet la seva tramesa rep alguna cosa per avaluar.
* El primer que envia la rep quan envia el segon. Tothom qui rep una tramesa n\'és avisat.
* L\'assignació també es fa quan deseu aquesta pàgina, quan comença la fase d\'avaluació, quan se suprimeix una tramesa i, fins que acaba el curs, cada 15 minuts.
* Si suprimiu una assignació a mà, la següent execució pot tornar a donar la mateixa tramesa al mateix participant.
* Les avaluacions ja assignades es conserven. No s\'assigna res després del termini d\'avaluació.

**Quan convé cada opció del nombre de revisions:**

* **per revisor**: quan tots els participants han d\'avaluar el mateix nombre de trameses. Les últimes poden quedar sense revisor.
* **per tramesa**: quan totes les trameses han d\'arribar a aquest nombre de revisors. Alguns participants n\'avaluen més que altres.

**Exemple:** amb 1 revisió per revisor, el tercer participant rep de seguida una de les dues trameses anteriors. La seva l\'avalua el quart.

Abans de tancar la fase d\'avaluació, reviseu les últimes trameses i completeu-les amb l\'assignació manual.';
$string['enabledinfo'] = 'Assigna les trameses a mesura que arriben durant la fase d\'avaluació';
$string['labelfornow'] = 'De moment';
$string['labelnow'] = 'Què cal fer ara';
$string['labelwait'] = 'Espereu';
$string['latesubmissionsdisabled'] = 'L\'assignació viva funciona durant la fase d\'avaluació, quan només s\'accepten trameses fora de termini. Per utilitzar-la, habiliteu «{$a}» als paràmetres del taller.';
$string['messageprovider:allocated'] = 'Heu rebut una tramesa per avaluar';
$string['notifysubject'] = '{$a->title}: {$a->activity}';
$string['notifytitles'] = 'Teniu {$a} trameses per avaluar';
$string['overview'] = 'Situació actual';
$string['overviewfine'] = 'Participants que ja han enviat: {$a}. Tots tenen alguna cosa per avaluar, i totes les trameses tenen revisor.';
$string['overviewhint'] = 'L\'assignació viva atén qui espera a mesura que arriben trameses noves. Per canviar alguna cosa ara, feu servir';
$string['overviewidle'] = 'Participants sense res per avaluar: {$a}';
$string['overviewmore'] = 'i {$a} més';
$string['overviewoverloaded'] = 'Participants amb més trameses de les configurades: {$a}';
$string['overviewunreviewed'] = 'Trameses sense revisor: {$a}';
$string['pluginname'] = 'Assignació viva';
$string['privacy:metadata'] = 'El mètode d\'assignació viva només desa els paràmetres de cada taller. Les assignacions que fa les desa l\'activitat Taller.';
$string['resultdisabled'] = 'S\'ha desactivat l\'assignació viva.';
$string['resultenabled'] = 'S\'ha activat l\'assignació viva.';
$string['saved'] = 'La vostra feina s\'ha desat el {$a}';
$string['taskallocate'] = 'Assigna les trameses d\'un taller';
$string['taskcheckwaiting'] = 'Cerca participants que esperen una tramesa per avaluar';
$string['tasknotifyreviewers'] = 'Avisa els participants que han rebut una tramesa per avaluar';
$string['textclosed'] = 'El termini va acabar el {$a}. La vostra feina està desada.';
$string['textdeadline'] = 'Termini: {$a}.';
$string['textmissing'] = 'Trameses que encara han d\'arribar: {$a}. Us avisarem quan arribin.';
$string['textnotopen'] = 'Ja hi ha una tramesa reservada per a vós: «{$a}».';
$string['textpending'] = 'En total teniu {$a} trameses per avaluar.';
$string['textsearching'] = 'Triga uns segons. Si sortiu d\'aquesta pàgina, la cerca continua i us avisarem quan hi hagi una tramesa per a vós.';
$string['textslow'] = 'La vostra feina està desada i la cerca continua. Us avisarem quan hi hagi una tramesa per a vós.';
$string['textwaiting'] = 'No cal que espereu en aquesta pàgina. Us avisarem quan n\'arribi una.';
$string['titleassess'] = 'Avalueu «{$a}»';
$string['titleclosed'] = 'El termini per avaluar ha acabat';
$string['titleexamples'] = 'Primer, avalueu les trameses d\'exemple';
$string['titlenotopen'] = 'L\'avaluació s\'obre el {$a}';
$string['titlesearching'] = 'S\'està cercant una tramesa perquè l\'avalueu';
$string['titleslow'] = 'La cerca triga més del normal';
$string['titlewaiting'] = 'Encara no hi ha res per avaluar';
$string['workshopsettings'] = 'Paràmetres del taller';
