<div class="page-header">
	<h1>
		<?php echo __('Installation'); ?>:
		<?php echo __('Database'); ?>
	</h1>
</div>
<div>
	<em><?php echo __('Enter connection data for your MySQL database. Note: your database must already exist before completing this step.'); ?></em>
	<p class="alert alert-info"><i class="icon-time"></i> <?php echo __('This step can take some time to complete, please be patient while it performs its installation tasks!'); ?></p>
</div>
<div>
	<hr>
	<?php echo $this->Form->create(null, array('class' => 'form-horizontal', 'url' => array('action' => 'database'))); ?>
		<div class="control-group">
			<label class="control-label" for="host"><?php echo __('Server Hostname'); ?></label>
			<div class="controls">
				<div class="input-prepend">
					<span class="add-on"><i class="icon-hdd"></i></span>
					<?php echo $this->Form->text('host', array('class' => 'input-large', 'id' => 'host', 'value' => $data['host'] ?? '')); ?>
				</div>
				<small><span class="help-inline"><?php echo __('for example mysql.example.com or localhost'); ?></span></small>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label" for="port"><?php echo __('Database Port'); ?></label>
			<div class="controls">
				<div class="input-prepend">
					<span class="add-on"><i class="icon-signal"></i></span>
					<?php echo $this->Form->text('port', array('class' => 'input-large', 'id' => 'port', 'value' => $data['port'] ?? '')); ?>
				</div>
				<small><span class="help-inline"><?php echo __('The default MySQL port is 3306'); ?></span></small>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label" for="database"><?php echo __('Database Name'); ?></label>
			<div class="controls">
				<div class="input-prepend">
					<span class="add-on"><i class="icon-asterisk"></i></span>
					<?php echo $this->Form->text('database', array('class' => 'input-large', 'id' => 'database', 'value' => $data['database'] ?? '')); ?>
				</div>
				<small><span class="help-inline"><?php echo __('Database must already exist!'); ?></span></small>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label" for="login"><?php echo __('Database username'); ?></label>
			<div class="controls">
				<div class="input-prepend">
					<span class="add-on"><i class="icon-user"></i></span>
					<?php echo $this->Form->text('login', array('class' => 'input-large', 'id' => 'login', 'value' => $data['login'] ?? '')); ?>
				</div>
				<small><span class="help-inline"><?php echo __('Username used to log into this database.'); ?></span></small>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label" for="password"><?php echo __('Database password'); ?></label>
			<div class="controls">
				<div class="input-prepend">
					<span class="add-on"><i class="icon-lock"></i></span>
					<?php echo $this->Form->password('password', array('class' => 'input-large', 'id' => 'password')); ?>
				</div>
				<small><span class="help-inline"><?php echo __('Password used to log into this database.'); ?></span></small>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label" for="email_from"><?php echo __('Email "from" address'); ?></label>
			<div class="controls">
				<div class="input-prepend">
					<span class="add-on"><i class="icon-envelope-alt"></i></span>
					<?php echo $this->Form->text('email_from', array('class' => 'input-large', 'id' => 'email_from', 'value' => $data['email_from'] ?? '')); ?>
				</div>
				<small><span class="help-inline"><?php echo __('Optional: the sender address of the e-mails XLRstats sends (account verification, password reset).'); ?></span></small>
			</div>
		</div>
		<hr>
		<input type="submit" value="<?php echo __('Set up configuration files and Database tables'); ?>" class="submit btn btn-success" />
	<?php echo $this->Form->end(); ?>
</div>
