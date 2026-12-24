<?php
/**
 * "A new release is available" bar at the top of the Dashboard, for super administrators.
 * It only reads the result of the last check (Dashboard > Updates, bin/cake cron); it never asks GitHub itself.
 */
use App\Service\UpdateService;
use Cake\Core\Configure;

$user = $this->get('user');
if (empty($user['AppUser']['group_id']) || (int)$user['AppUser']['group_id'] !== (int)Configure::read('permissions.superAdminGroupId', 1)
	|| $this->getName() === 'Updates' || !filter_var(Configure::read('options.update_check', '1'), FILTER_VALIDATE_BOOLEAN)) {
	return;
}
$service = new UpdateService();
$latest = $service->cachedLatest();
if ($latest === null || !$service->isNewer($latest)) {
	return;
}
?>
<div class="alert alert-info">
	<?php echo __('XLRstats {0} is available (you have {1}).', h((string)$latest['version']), h($service->installedVersion())); ?>
	<?php echo $this->Html->link(__('Updates'), ['plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Updates', 'action' => 'index', 'server' => null], ['class' => 'btn btn-small btn-primary']); ?>
</div>
