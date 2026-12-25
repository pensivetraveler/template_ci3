<?php
extract(trans_formdata_dit_type($formData));
?>
<div class="position-relative">
	<div class="authentication-wrapper authentication-basic container-p-y p-4 p-sm-0">
		<div class="authentication-inner py-6">
			<!-- Login -->
			<div class="card p-md-7 p-1">
				<?php if(isset($hideLogoAtLogin)&&$hideLogoAtLogin === false): ?>
				<!-- Logo -->
				<div class="app-brand justify-content-center mt-5">
					<a href="<?=base_url('admin')?>" class="app-brand-link gap-2">
						<span class="app-brand-logo demo">
							<?php if(file_exists(PLATFORM_ASSET_IMG_PATH.'logo.png')): ?>
							<img src="<?=base_url(PLATFORM_ASSET_IMG_URI.'logo.png')?>" alt="logo">
							<?php else: ?>
							<img src="https://placehold.co/400x200?text=Logo" alt="logo-sample">
							<?php endif; ?>
						</span>
					</a>
				</div>
				<!-- /Logo -->
				<?php endif; ?>

				<div class="card-body mt-1">
					<p class="mb-5 text-center"><?=lang('Verify Admin Account')?></p>
					<?php
						echo form_open('', [
							'id' => $formWidgetId.'-form',
							'data-widget' => $formWidgetId,
							'class' => "needs-validation form-type-page",
							'data-no-submit' => 'true',
						], []);
					?>
						<div class="col-sm-12 form-validation-unit">
							<div class="input-group input-group-merge">
								<div class="form-floating form-floating-outline">
									<?php
										echo form_input(
											[
												'type' => $id['type'],
												'name' => $id['field'],
												'id' => $id['id'],
											],
											set_admin_form_value($id['field'], $id['default'], null, false),
											$id['attributes']
										);
										echo form_label(lang($id['label']), $id['id']);
									?>
								</div>
							</div>
						</div>
						<div class="col-sm-12 form-validation-unit">
							<div class="input-group input-group-merge form-password-toggle">
								<div class="form-floating form-floating-outline">
									<?php
										echo form_password(
											[
												'name' => $password['field'],
												'id' => $password['id'],
											],
											set_admin_form_value($password['field'], $password['default'], null, false),
											$password['attributes']
										);
										echo form_label(lang($password['label']), $password['id']);
									?>
								</div>
								<span class="input-group-text cursor-pointer">
									<i class="ri-eye-off-line"></i>
								</span>
							</div>
						</div>
						<div class="col-sm-12 form-validation-unit">
							<div class="mb-5 d-flex justify-content-between mt-5">
								<div class="form-check mt-2">
									<?php
										echo form_checkbox([
											'name' => $autologin['field'],
											'id' => $autologin['id'],
											'class' => 'form-check-input',
										], '1', false, $autologin['attributes']);
										echo form_label(lang($autologin['label']), $autologin['id']);
									?>
								</div>
								<div>
									<?php if(find_id_enabled()): ?>
									<a href="<?=base_url($this->flag.'/auth/findId')?>" class="float-start mb-1 mt-2">
										<span><?=lang('Find ID')?></span>
									</a>
									<?php endif; ?>
									<?php if(find_id_enabled() && find_password_enabled()): ?>
									<span class="d-inline-block mb-1 mt-2 text-primary">&nbsp;|&nbsp;</span>
									<?php endif; ?>
									<?php if(find_password_enabled()): ?>
									<a href="<?=base_url($this->flag.'/auth/findPassword')?>" class="float-end mb-1 mt-2">
										<span><?=lang('Find Password')?></span>
									</a>
									<?php endif; ?>
								</div>
							</div>
						</div>
						<div>
							<button class="btn btn-primary d-grid w-100" type="submit"><?=lang('Login')?></button>
						</div>
					<?php
						echo form_close();
					?>
				</div>
			</div>
			<!-- /Login -->
			<img
				alt="mask"
				src="<?=base_url('/public/assets/builder/img/illustrations/auth-basic-login-mask-light.png')?>"
				class="authentication-image d-none d-lg-block"
				data-app-light-img="illustrations/auth-basic-login-mask-light.png"
				data-app-dark-img="illustrations/auth-basic-login-mask-dark.png" />
		</div>
	</div>
</div>
