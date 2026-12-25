<div class="row mb-3 form-validation-unit">
	<?=get_builder_form_label($item, ['class' => 'col-sm-2 col-form-label text-primary fw-bolder'])?>
	<div class="col-sm-10">
		<?php
			echo form_input(
				[
					'type' => 'hidden',
					'name' => $item['field'].'_unique',
					'id' => $item['id'].'_unique',
				]
			);
		?>
		<div class="input-group input-group-merge">
			<?php
				echo get_admin_form_ico($item);
				echo form_input(
					[
						'type' => $item['type'],
						'name' => $item['field'],
						'id' => $item['id'],
					],
					set_admin_form_value($item['field'], $item['default'], null, false),
					$item['attributes']
				);
				echo form_button([
					'data-rel-field' => $item['field'],
					'type' => 'button',
					'class' => 'btn btn-outline-primary waves-effect btn-dup-check',
				], lang('Check'), [
					'data-action' => 'check-duplicate',
					'disabled' => 'disabled',
				]);

			?>
		</div>
		<?=get_admin_form_text($item)?>
	</div>
</div>
