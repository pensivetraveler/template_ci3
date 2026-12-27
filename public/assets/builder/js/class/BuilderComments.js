/**
 * 댓글(block.comments) 인스턴스: 레코드 하나의 댓글·답글 목록과 입력 폼.
 * 요소는 자기 [data-widget] 안에서만 찾는다 (뷰 layout/block_comments.php). 댓글 내용·작성자는 사용자가 쓴 글자라 이스케이프해 넣는다.
 *
 * 설정(common.WIDGETS[id]): COMMENT_API_URI, COMMENT_FIELD(대상 레코드를 가리키는 필드). 레코드의 키는 context.KEY 다
 * (상세에 딸린 댓글은 설정 owner 로 그 상세의 것을 읽는다)
 */
class BuilderComments {
	constructor(element, id, config) {
		this.element = element;
		this.id = id;
		this.config = config;
		this.context = BuilderWidgets.context(id);
		this.form = element.querySelector('form');
		this.fv = null;
		this.request = null;
		this.isDestroyed = false;
	}

	init() {
		this.form[this.config.COMMENT_FIELD].value = this.targetKey;
		this.fv = this.createValidation();

		$(this.element)
			.on('click.builderComments', '.btn-comment', (e) => this.onAction(e.target))
			.on('click.builderComments', '.btn-write-cancel', () => this.resetForm());

		this.reload();
	}

	/** 검증·이벤트를 지우고, 아직 오지 않은 응답이 지운 요소를 그리지 않게 한다 (BuilderWidgets.unmount) */
	destroy() {
		this.isDestroyed = true;
		$(this.element).off('.builderComments');
		this.fv?.destroy();
		this.fv = null;
		this.request?.abort();
	}

	/** 댓글이 달린 레코드의 키 */
	get targetKey() {
		const key = this.context.KEY;
		return (isObject(key) ? key[this.config.COMMENT_FIELD] : key) ?? '';
	}

	part(name) {
		return this.element.querySelector(`[data-comment="${name}"]`);
	}

	reload() {
		// 조건 없이 부르면 API 가 모든 댓글을 준다. 지운 뒤 늦게 온 저장·삭제 알림의 콜백도 여기로 온다
		if(this.isDestroyed || !this.targetKey) return;

		this.request = executeAjax({
			url: this.config.COMMENT_API_URI,
			method: 'get',
			data: { [this.config.COMMENT_FIELD]: this.targetKey },
			success: (response) => this.render(response.data),
			error: (jqXHR) => console.warn(jqXHR.responseJSON),
		});
	}

	render(comments) {
		if(this.isDestroyed) return;
		this.part('list').innerHTML = comments.map((comment) => this.renderComment(comment)).join('');
		this.resetForm();
	}

	/** 고치고 지울 수 있는지는 서버가 알린다. 그 값이 없는 댓글 API 는 자기 댓글만 */
	isEditable(comment) {
		return comment.editable_yn ?? comment.mine_yn;
	}

	isRemovable(comment) {
		return comment.removable_yn ?? comment.mine_yn;
	}

	renderButtons(comment, isReply = false) {
		const button = (name, color, label) => `<button class="btn p-1 btn-outline-${color} btn-comment btn-comment-${name}">${escapeHtml(getLocale(label, common.LOCALE))}</button>`;
		return (isReply ? '' : button('reply', 'primary', 'Reply'))
			+ (this.isEditable(comment) ? button('edit', 'primary', 'Edit') : '')
			+ (this.isRemovable(comment) ? button('delete', 'danger', 'Delete') : '');
	}

	renderBody(comment, isReply = false) {
		const date = comment.created_dt.substring(0, 10).replace(/-/g, '.');
		const time = comment.created_dt.substring(11);
		return `
			<div class="d-flex comment-wrap">
				<div class="comment-info">
					<div class="w-px-200 me-4 comment-creater">${escapeHtml(comment.creater.name)} (${escapeHtml(comment.creater.id)})</div>
					<div class="flex-fill me-8 comment-content">${escapeHtml(comment.content)}</div>
				</div>
				<div class="d-flex justify-content-end align-items-center comment-btns">
					<div class="btn-wrap">${this.renderButtons(comment, isReply)}</div>
					<div class="text-end w-px-100 comment-time">${escapeHtml(date)}<br>${escapeHtml(time)}</div>
				</div>
			</div>`;
	}

	renderComment(comment) {
		const replies = comment.reply_list.map((reply) => `
			<li class="ms-8 py-4" data-comment-id="${escapeHtml(reply.comment_id)}" data-mine-yn="${escapeHtml(reply.mine_yn)}" data-editable-yn="${escapeHtml(this.isEditable(reply))}" data-removable-yn="${escapeHtml(this.isRemovable(reply))}" data-comment-depth="1">
				<i class="ri-corner-down-right-line"></i>${this.renderBody(reply, true)}
			</li>`).join('');

		return `
			<li class="py-6" data-comment-id="${escapeHtml(comment.comment_id)}" data-mine-yn="${escapeHtml(comment.mine_yn)}" data-editable-yn="${escapeHtml(this.isEditable(comment))}" data-removable-yn="${escapeHtml(this.isRemovable(comment))}" data-comment-depth="0" data-is-admin="${escapeHtml(comment.is_admin)}">
				${this.renderBody(comment)}
				<ul class="comment-reply-list list-unstyled rounded-2">${replies}</ul>
			</li>`;
	}

	resetForm() {
		this.form.parent_id.value = 0;
		this.form.comment_id.value = 0;
		this.form.content.value = '';
		this.form.depth.value = 0;
		this.part('target-content').innerText = '';
		this.part('target').setAttribute('data-loaded', 'false');
	}

	/** 답글·수정 대상을 입력 칸 위에 보여 준다 */
	showTarget(content, action) {
		this.part('target-content').innerText = makeEllipsis(content, 20);
		this.part('target').setAttribute('data-loaded', 'true');
		this.part('target-action').innerText = getLocale(action, common.LOCALE);
	}

	/** 댓글의 답글·수정·삭제 버튼 */
	onAction(button) {
		const item = button.closest('li');
		const commentId = item.getAttribute('data-comment-id');
		const content = item.querySelector('.comment-content').innerText;
		this.resetForm();

		if(button.classList.contains('btn-comment-reply')) {
			this.form.parent_id.value = commentId;
			this.form.depth.value = 1;
			this.showTarget(content, 'Reply');
			return;
		}

		const isDelete = button.classList.contains('btn-comment-delete');
		if(item.getAttribute(isDelete ? 'data-removable-yn' : 'data-editable-yn') !== 'true') {
			showAlert({
				type: 'warning',
				text: getLocale("It's not my comment.", 'ko'),
			});
			return;
		}

		this.form.comment_id.value = commentId;
		if(button.classList.contains('btn-comment-edit')) {
			this.showTarget(content, 'Edit');
			this.form.content.value = content;
		}
		if(isDelete) this.confirmDelete(commentId);
	}

	confirmDelete(commentId) {
		Swal.fire({
			title: '<h5>'+getLocale('Do you really want to delete?', common.LOCALE)+'</h5>',
			showCancelButton: true,
			confirmButtonText: getLocale('Delete', common.LOCALE),
			cancelButtonText: getLocale('Cancel', common.LOCALE),
			customClass: {
				confirmButton: 'btn btn-danger me-3 waves-effect waves-light',
				cancelButton: 'btn btn-outline-secondary waves-effect'
			},
			buttonsStyling: false
		}).then((result) => {
			if(!result.isConfirmed) return;
			executeAjax({
				url: `${this.config.COMMENT_API_URI}/${commentId}`,
				method: 'delete',
				after: {
					callback: showAlert,
					params: {
						type: 'success',
						title: 'Complete',
						text: 'Delete Completed',
						callback: () => this.reload(),
					},
				},
			});
		});
	}

	createValidation() {
		return FormValidation.formValidation(this.form, {
			fields: {
				content: {
					validators: {
						notEmpty: {
							message: 'The comment is required',
						},
					},
				},
			},
			plugins: {
				trigger: new FormValidation.plugins.Trigger(),
				bootstrap5: new FormValidation.plugins.Bootstrap5({
					eleValidClass: '',
					rowSelector: () => '.form-validation-unit',
				}),
				submitButton: new FormValidation.plugins.SubmitButton(),
				autoFocus: new FormValidation.plugins.AutoFocus(),
			},
		}).on('core.form.validating', () => {
			this.form._event.value = 'submit';
		}).on('core.form.valid', () => this.submit());
	}

	submit() {
		const commentId = this.form.comment_id.value;
		submitAjax(this.form, {
			url: this.config.COMMENT_API_URI + (commentId ? '/'+commentId : ''),
			success: () => {
				showAlert({
					type: 'success',
					title: 'Complete',
					text: 'Registered Successfully',
					callback: () => this.reload(),
				});
			},
			error: (jqXHR) => {
				console.warn(jqXHR.responseJSON);
				if(jqXHR.status === 422) {
					(jqXHR.responseJSON?.errors ?? []).forEach((error) => {
						if(this.fv && Object.hasOwn(this.fv.fields, error.param)) {
							this.fv.updateFieldStatus(error.param, 'Invalid', customValidatorsPreset.inflector(error.type));
						}
					});
				}else{
					showAlert({
						type: 'warning',
						text: getAjaxErrorMessage(jqXHR),
						callback: () => this.reload(),
					});
				}
			},
		});
	}
}

BuilderWidgets.register('block.comments', (element, id, config) => new BuilderComments(element, id, config));
