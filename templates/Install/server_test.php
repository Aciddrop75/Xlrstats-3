<div class="page-header">
	<h1>
		<?php echo __('Installation'); ?>:
		<?php echo __('Running server test...'); ?>
	</h1>
</div>
<div class="row-fluid">
	<div class="span12">
		<?php if ($success): ?>
			<p class="alert alert-success"><i
					class="icon-large icon-ok-sign"></i> <?php echo __("Congratulations! Your server meets the basic software requirements."); ?>
			</p>
			<?php echo $this->Form->create(null, array('url' => array('action' => 'serverTest'))); ?>
				<input type="hidden" name="test" value="1"/>
				<fieldset class="install-button">
					<input class="submit btn btn-success" type="submit" value="<?php echo __('Continue'); ?>">
				</fieldset>
			<?php echo $this->Form->end(); ?>
		<?php else: ?>
			<p class="alert alert-error"><i
					class="icon-large icon-warning-sign"></i> <?php echo __("Oops. There's a server compatibility issue. See below."); ?>
			</p>
			<ul>
				<?php foreach ($tests as $name => $testNode): ?>
					<?php if (!$testNode['test']): ?>
						<li><em><?php echo h($testNode['msg']); ?></em><br/></li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
			<p class="alert alert-info">
				<?php echo __('Please fix the issues above and click the button below to check again. Contact your hosting provider if you don\'t know how.'); ?>
			</p>
			<?php echo $this->Html->link(__('Check Again'), array(
					'plugin' => null,
					'prefix' => false,
					'controller' => 'Install',
					'action' => 'serverTest'
				),
				array(
					'class' => 'btn btn-info btn-block'
				)
			);?>
		<?php endif; ?>
	</div>
</div>
