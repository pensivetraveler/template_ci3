// 일치 검증의 비교 대상. 그룹 이름으로 묶인 입력(group[field])도 찾는다
function findCompareField(form, field) {
	return form.querySelector(`[name="${field}"]`) ?? form.querySelector(`[name$="[${field}]"]`);
}

const customValidatorsPreset = {
	inflector: function(name) {
		let res = '';
		if(Object.hasOwn(this.rules, name) && Object.hasOwn(this.rules[name], 'validatorName')){
			res = this.rules[name].validatorName;
		}
		return res;
	},
	extractor : function(regex, rule) {
		const regexp = new RegExp(regex);
		return rule.match(regexp);
	},
	rules : {
		exact_length : {
			regex : '^exact_length\\[(\\d+)\\]$',
			options : function(form, item, matches) {
				return {
					min: parseInt(matches[1]),
					max: parseInt(matches[1]),
				};
			},
			validatorName : 'stringLength',
		},
		min_length : {
			regex : '^min_length\\[(\\d+)\\]$',
			options : function(form, item, matches) {
				return {
					min: parseInt(matches[1])
				}
			},
			validatorName : 'stringLength',
		},
		max_length : {
			regex : '^max_length\\[(\\d+)\\]$',
			options : function(form, item, matches) {
				return {
					max: parseInt(matches[1]),
				};
			},
			validatorName : 'stringLength',
		},
		min : {
			regex : '^min\\[(\\d+)\\]$',
			options : function(form, item, matches) {
				return {
					min: parseInt(matches[1]),
					message: replaceValidationMessage(getLocale('form_validation_greater_than_equal_to'), {
						field: form.querySelector(item.selector).name,
						param: matches[1],
					}),
				};
			},
			validatorName : 'greaterThan',
		},
		max : {
			regex : '^max\\[(\\d+)\\]$',
			options : function(form, item, matches) {
				return {
					max: parseInt(matches[1]),
					message: replaceValidationMessage(getLocale('form_validation_less_than_equal_to'), {
						field: form.querySelector(item.selector).name,
						param: matches[1],
					}),
				};
			},
			validatorName : 'lessThan',
		},
		matches : {
			regex : '^matches\\[(.*?)\\]$',
			options : function(form, item, matches) {
				return {
					compare: function() {
						return findCompareField(form, matches[1]).value;
					},
				};
			},
			validatorName : 'identical',
		},
		password_matches : {
			regex : '^password_matches\\[(.*?)\\]$',
			options : function(form, item, matches) {
				return {
					compare: function() {
						return findCompareField(form, matches[1]).value;
					},
				};
			},
			validatorName : 'identical',
		},
		required_if_value : {
			regex : '^required_if_value\\[(.*?)\\]$',
			options : function(form, item, matches) {
				return {
					field: matches[1].split('|')[0],
					value: matches[1].split('|')[1],
				};
			},
			validatorName : 'requiredIfValue',
		},
		required_if_empty_data : {
			regex : '^required_if_empty_data\\[(.*?)\\]$',
			options : function(form, item, matches) {
				return {
					listId: `${form.querySelector(item.selector).id}-list`,
				};
			},
			validatorName : 'requiredIfEmpty',
		},
		required_if_empty_file : {
			regex : '^required_if_empty_file\\[(.*?)\\]$',
			options : function(form, item, matches) {
				return {
					listId: `${form.querySelector(item.selector).id}-list`,
				};
			},
			validatorName : 'requiredIfEmpty',
		},
		required_if_article_file_empty : {
			regex : '^required_if_article_file_empty$',
			options : function(form, item, matches) {
				return {
					listId: `${form.querySelector(item.selector).id}-list`,
				};
			},
			validatorName : 'requiredIfEmpty',
		},
		required_mod : {
			regex : '^required_mod\\[(.*?)\\]$',
			options : function(form, item, matches) {
				return {
					mod: matches[1],
				};
			},
			validatorName : 'requiredMod',
		},
		is_numeric : {
			regex : '',
			options : function(form, item, matches) {
				return {};
			},
			validatorName : 'isNumeric',
		},
		is_unique : {
			regex : '^is_unique\\[(.*?)\\]$',
			options : function(form, item, matches) {
				const name = `${form.querySelector(item.selector).name}_unique`;
				const hiddenId = form.querySelector(`[name="${name}"]`) ? form.querySelector(`[name="${name}"]`).id : null;
				return {
					hiddenId: hiddenId,
				};
			},
			validatorName : 'isUnique',
		},
		max_files : {
			regex : '^max_files\\[(.*?)\\]$',
			options : function(form, item, matches) {
				const max = matches[1].split('|')[0];
				return {
					listId: `${form.querySelector(item.selector).id}-list`,
					max : matches[1].split('|')[0],
				};
			},
			validatorName : 'checkFileCounts',
		},
		dropzone_required : {
			regex : '^dropzone_required$',
			options : function(form, item, matches) {
				return {
					dropzoneId: form.querySelector(item.selector).closest('.dropzone-wrapper').id,
				};
			},
			validatorName : 'dropzoneRequired',
			message : '최소 1개의 파일을 업로드하세요.'
		},
		concat : {
			regex : '^concat\\[(.*?)\\]$',
			options : function(form, item, matches) {
				return {
					fields: matches[1].split('|')[0],
					separator: matches[1].split('|')[1],
				};
			},
			validatorName : 'concatFields',
		},
	},
	validators : {
		baseValidator : function () {
			return {
				validate: function(input) {
					let valid = false;
					const node = input.element;
					const form = node.closest('form');

					return {
						node: node,
						form: form,
						valid: valid,
					};
				},
			}
		},
		requiredIfValue : function() {
			return {
				validate: function(input) {
					let valid = false;
					const node = input.element;
					const form = node.closest('form');

					const field = input.options.field;
					const value = input.options.value;

					valid = true;
					if(form.querySelector(`[name=${field}]`)) {
						if(form.querySelector(`[name=${field}]`).value == value) valid = !isEmpty(node.value);
					}

					return {
						node: node,
						form: form,
						valid: valid,
					};
				},
			}
		},
		requiredMod : function() {
			return {
				validate: function(input) {
					let valid = false;
					const node = input.element;
					const form = node.closest('form');
					const mode = form['_mode'].value;
					const required = formModeIncludes(input.options.mod.split('|'), mode);

					if(required) {
						valid = node.value !== null && node.value !== '' && node.value.trim() !== '';
					}else{
						valid = true;
					}

					return {
						node: node,
						form: form,
						valid : valid,
						mode: mode,
						required: required,
					};
				}
			}
		},
		requiredIfEmpty : function() {
			return {
				validate: function(input) {
					let valid = false;
					const node = document.getElementById(input.element.id);
					const form = node.closest('form');
					const list = document.getElementById(input.options.listId);

					if(list.children.length > 0) {
						valid = true;
					}else{
						valid = node.value !== null && node.value !== '' && node.value.trim() !== '';
					}

					return {
						node: node,
						form: form,
						valid : valid,
						list: list,
					};
				}
			}
		},
		isNumeric : function() {
			return {
				validate: function(input) {
					let valid = false;
					const node = input.element;
					const form = node.closest('form');

					// 값이 문자열일 경우, 숫자로 변환할 수 있는지 확인
					if (typeof input.element.value === 'string') valid = /^-?\d*\.?\d+$/.test(input.element.value);
					// 값이 숫자일 경우, 문자열로 변환 후 검사
					if (typeof input.element.value === 'number') valid = /^-?\d*\.?\d+$/.test(input.element.value.toString());

					return {
						node: node,
						form: form,
						valid: valid,
					};
				}
			}
		},
		server : function () {
			// 서버 422 메시지 표시용. 값이 바뀌어 재검증되면 통과시켜 메시지를 지움
			return {
				validate: function(input) {
					return { valid: true };
				}
			}
		},
		regexpMulti : function () {
			return {
				validate: function(input) {
					const value = input.value;
					if(value === '' || value === null || value === undefined) return { valid: true };
					const failed = (input.options.list || []).find((item) => !item.regexp.test(value));
					if(!failed) return { valid: true };
					return {
						valid: false,
						...(failed.message && { message: failed.message }),
					};
				}
			}
		},
		isUnique : function () {
			return {
				validate: function(input) {
					let valid = false;
					const node = input.element;
					const form = node.closest('form');

					let message = '';
					if(form['_event'].value !== 'submit') {
						valid = true;
					}else{
						const mode = form['_mode'].value;
						if(input.options.hiddenId) valid = form.querySelector(`#${input.options.hiddenId}`).value === '1';
						if(!valid && formModeName(mode) === 'update' && node.getAttribute('data-original-value') === node.value) valid = true;
						// 읽기 전용 칸은 사용자가 바꿀 수 없으므로 중복 검사 대상이 아님
						if(!valid && (node.readOnly || node.disabled)) valid = true;
						if(!valid) message = '중복 검사를 실행해주세요.';
					}

					return {
						node: node,
						form: form,
						valid: valid,
						hidden: form.querySelector(`#${input.options.hiddenId}`),
						...(message && {message : message}),
					};
				}
			}
		},
		checkFileCounts : function() {
			return {
				validate: function(input) {
					let valid = false;
					const node = input.element;
					const form = node.closest('form');
					const list = document.getElementById(input.options.listId);
					const max = parseInt(input.options.max);

					valid = list.children.length < max;

					return {
						node: node,
						form: form,
						valid: valid,
						list: list,
						max: max,
					};
				}
			}
		},
		dropzoneRequired : function() {
			return {
				validate: function(input) {
					let valid = false;
					const node = input.element;
					const form = node.closest('form');
					let wrapper = null;

					const wrapperId = input.options.dropzoneId;
					const dropzoneInstances = Dropzone.instances;
					for(const zone of dropzoneInstances) {
						if(zone.element.id === wrapperId) {
							wrapper = zone;
						}
					}

					if(wrapper) {
						if(wrapper.mockup !== undefined && wrapper.mockup === true) {
							valid = true;
						}else{
							valid = wrapper.files.length > 0;
						}
					}

					return {
						node: node,
						form: form,
						valid: valid,
						count: wrapper?wrapper.files.length:0,
					}
				}
			}
		},
		concatFields : function () {
			return {
				validate: function (input) {
					const node = input.element;
					const form = node.closest('form');

					const fields = input.options.fields.split(',');
					const separator = input.options.separator;
					let valid = fields.length > 0;
					const values = [];

					if(valid) {
						for(const field of fields) {
							if(!form[field].value.length) valid = false;
							values.push(form[field].value);
						}
						if(valid) form[node.name].value = values.join(separator === undefined?'':entityToLiteral(separator));
					}

					return {
						fields: fields,
						concat: values.join(separator),
						node: node,
						form: form,
						valid: valid,
					};
				}
			}
		}
	},
};
