<div class="page-header">
	<h1>
		<?php echo __('Installation'); ?>:
		<?php echo __('Finish'); ?>
	</h1>
</div>
<p class="alert alert-info"><?php echo __('The installation is almost complete. The installer could not write the file config/install.lock yet: make sure the config folder is writable by the web server and refresh this page.'); ?></p>
<p><?php echo $this->Html->link(__('Try again'), array('plugin' => null, 'prefix' => false, 'controller' => 'Install', 'action' => 'finish'), array('class' => 'btn btn-success')); ?></p>
