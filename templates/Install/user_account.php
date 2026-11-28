<div class="page-header">
	<h1>
		<?php echo __('Installation'); ?>:
		<?php echo __('Administrator account'); ?>
	</h1>
</div>
<p><?php echo __('Please enter the administrative username and password to use when signing into this installation.'); ?></p>
<hr>
<?php
$this->Form->setTemplates(array('error' => '<span class="help-inline text-error">{{content}}</span>'));
echo $this->Form->create($user, array('class' => 'form-horizontal', 'url' => array('action' => 'userAccount')));
?>
<div class="control-group">
	<label class="control-label" for="username"><?php echo __('Username'); ?></label>
	<div class="controls">
		<div class="input-prepend">
			<span class="add-on"><i class="icon-user"></i></span>
			<?php echo $this->Form->text('username', array('class' => 'input-large', 'id' => 'username', 'value' => $user->get('username'))); ?>
		</div>
		<small><span class="help-inline"><?php echo __('The username/display name'); ?></span></small>
		<?php echo $this->Form->error('username'); ?>
	</div>
</div>
<div class="control-group">
	<label class="control-label" for="email"><?php echo __('Email'); ?></label>
	<div class="controls">
		<div class="input-prepend">
			<span class="add-on"><i class="icon-envelope-alt"></i></span>
			<?php echo $this->Form->text('email', array('class' => 'input-large', 'id' => 'email', 'value' => $user->get('email'))); ?>
		</div>
		<small><span class="help-inline"><?php echo __('The email address is used to log in to XLRstats.'); ?></span></small>
		<?php echo $this->Form->error('email'); ?>
	</div>
</div>
<div class="control-group">
	<label class="control-label" for="password"><?php echo __('Password'); ?></label>
	<div class="controls">
		<div class="input-prepend">
			<span class="add-on"><i class="icon-lock"></i></span>
			<?php echo $this->Form->password('password', array('class' => 'input-large', 'id' => 'password')); ?>
		</div>
		<small><span class="help-inline"><?php echo __('The password you will use to login to XLRstats.'); ?></span></small>
		<?php echo $this->Form->error('password'); ?>
	</div>
</div>
<div class="control-group">
	<label class="control-label" for="temppassword"><?php echo __('Confirm Password'); ?></label>
	<div class="controls">
		<div class="input-prepend">
			<span class="add-on"><i class="icon-lock"></i></span>
			<?php echo $this->Form->password('temppassword', array('class' => 'input-large', 'id' => 'temppassword')); ?>
		</div>
		<small><span class="help-inline"><?php echo __('Type your password again to confirm.'); ?></span></small>
		<?php echo $this->Form->error('temppassword'); ?>
	</div>
</div>
<hr>
<fieldset>
	<input class="submit btn btn-success" type="submit" value="<?php echo __('Install Super Admin Account'); ?>" />
</fieldset>
<?php echo $this->Form->end(); ?>
