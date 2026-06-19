<?php
/* Copyright */

// Load Dolibarr environment, whether the module is installed in htdocs/custom/facturx or htdocs/facturx.
$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
	$res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
}
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] === $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1)).'/main.inc.php')) {
	$res = @include substr($tmp, 0, ($i + 1)).'/main.inc.php';
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1))).'/main.inc.php')) {
	$res = @include dirname(substr($tmp, 0, ($i + 1))).'/main.inc.php';
}
if (!$res && file_exists('../main.inc.php')) {
	$res = @include '../main.inc.php';
}
if (!$res && file_exists('../../main.inc.php')) {
	$res = @include '../../main.inc.php';
}
if (!$res && file_exists('../../../main.inc.php')) {
	$res = @include '../../../main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

$langs->loadLangs(array('admin', 'facturx@facturx'));

if (!$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$token = newToken();

if ($action === 'save' && GETPOST('token', 'alpha') === $_SESSION['newtoken']) {
	dolibarr_set_const($db, 'FACTURX_PROFILE', GETPOST('FACTURX_PROFILE', 'alpha'), 'chaine', 0, '', $conf->entity);
	setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

llxHeader('', $langs->trans('FacturxSetup'));

print load_fiche_titre($langs->trans('FacturxSetup'), '', 'bill');

print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.$token.'">';
print '<input type="hidden" name="action" value="save">';

print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans('FacturxProfile').'</td><td>';
print '<select name="FACTURX_PROFILE" class="flat">';
$profile = getDolGlobalString('FACTURX_PROFILE', 'EN16931');
foreach (array('EN16931', 'BASIC', 'EXTENDED') as $value) {
	print '<option value="'.$value.'"'.($profile === $value ? ' selected' : '').'>'.$value.'</option>';
}
print '</select></td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans('FacturxInvoiceModel').'</td><td><strong>facturx</strong></td></tr>';
print '</table>';
print '</div>';

print '<div class="center">';
print '<input type="submit" class="button button-save" value="'.$langs->trans('Save').'">';
print '</div>';
print '</form>';

print '<br>';
print '<div class="opacitymedium">'.$langs->trans('FacturxSetupHelp').'</div>';
print '<br>';
print '<div class="center">';
print '<a class="button" target="_blank" rel="noopener noreferrer" href="https://paypal.me/facturex2026">'.$langs->trans('FacturxSupportPaypal').'</a>';
print '</div>';

llxFooter();
$db->close();
