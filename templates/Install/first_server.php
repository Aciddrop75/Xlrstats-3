<div class="page-header">
	<h1>
		<?php echo __('Installation'); ?>:
		<?php echo __('The first server'); ?>
	</h1>
</div>
<div class="servers form">
<?php echo $this->Form->create($server, array('url' => array('action' => 'firstServer'))); ?>
	<fieldset>
		<legend><?php echo __('Add the initial Server'); ?></legend>
	<?php
		echo $this->Form->control('gamename', array('type' => 'select', 'options' => $games, 'empty' => '(choose one)', 'label' => 'Game'));
		echo $this->Form->control('servername', array('label' => 'The name of the server'));
		echo $this->Form->control('dbhost', array('label' => 'B3 Database hostname (or IP address)'));
		echo $this->Form->control('dbuser', array('label' => 'The DB user'));
		echo $this->Form->control('dbpass', array('type' => 'password', 'label' => 'The DB password'));
		echo $this->Form->control('dbname', array('label' => 'The name of the DB'));
		echo $this->Form->control('statusurl', array('label' => 'URL to your status.xml file (or leave empty when using the B3 DB for the statusinfo)'));
	?>
	</fieldset>
<?php
echo $this->Form->submit('Add the Server', array('class' => 'btn btn-success'));
echo $this->Form->end();
?>
</div>
