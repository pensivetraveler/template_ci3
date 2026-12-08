$(function() {
    if(document.querySelector('#formRecord')) {
        const form = document.querySelector('#formRecord');

        form.querySelectorAll('input, textarea, select').forEach(function (node) {
            if (node.type === 'hidden') return;

            node.addEventListener('change', function () {
                if (
                    // form.name 은 name 입력칸이 있으면 그 입력칸을 가리킨다
                    common.FORM_LIFECYCLE?.[form.getAttribute('name')]?.refreshPlugins === true
                ) {
                    node.setAttribute('data-input-changed', 'true');
                }
            });
        });
    }

    $('.select2, .select2-repeater').on('select2:select', function (e) {
        document.querySelector(`#${e.target.id}`).setAttribute('data-input-changed', true);
    });

    $('.select2, .select2-repeater').on('select2:unselect', function (e) {
        document.querySelector(`#${e.target.id}`).setAttribute('data-input-changed', false);
    });

    // selectpicker label 관련 class 제어
    $('body').on('show.bs.select', '.selectpicker', function() {
        $(this).closest('.form-floating').addClass('form-floating-bootstrap-select-label');
    });

    $('body').on('hide.bs.select', '.selectpicker', function() {
        $(this).closest('.form-floating').removeClass('form-floating-bootstrap-select-label');
    });

    window.addEventListener('addRepeaterItem', function (e) {
        console.log('Repeater item is added.');

        const node = e.detail.node;

        // select2-repeater
        // 새 행 안의 select2-repeater 만 다시 건다. 전에는 화면 전체의 .select2-container 를 지워 일반 select2 칸이 사라졌다
        // (리피터 클래스가 '5-repeater' 로 잘못 붙어 이 분기가 돌지 않다가 d0f122d 에서 살아남, v3.2 감사)
        if($(node).find('.select2-repeater').length > 0){
            $(node).find('select.select2-repeater').each(function () {
                const $this = $(this);
                // 행을 복제하면 원본의 select2 표시 부분과 상태 속성이 같이 따라온다
                $this.siblings('.select2-container').remove();
                $this.removeClass('select2-hidden-accessible').removeAttr('data-select2-id aria-hidden tabindex');
                $this.find('option').removeAttr('data-select2-id');
                $this.select2({
                    allowClear: true,
                    dropdownParent: $this.closest('.position-relative').length ? $this.closest('.position-relative') : $this.parent(),
                    placeholder: $this.data('placeholder'),
                    width: '100%',
                });
            });
            focusSelect2($(node));
        }

        // selectpicker
        if($(node).find('.selectpicker').length > 0){
            // Reinitialize selectpicker for the new row
            $(node).find('.form-floating-bootstrap-select').each((k, wrap) => {
                const $wrap = $(wrap);
                const select = $wrap.find('select.selectpicker')[0];
                const label = $wrap.find('.bootstrap-select + label')[0];

                if (!select) return;

                const selectHtml = select.outerHTML;
                const labelHtml = label ? label.outerHTML : '';

                $wrap
                    .removeClass('form-floating-bootstrap-select')
                    .html(selectHtml + labelHtml);

                $wrap.find('select.selectpicker option.bs-title-option').remove();

                initSelectpicker($wrap);
                // $(node).find('select.selectpicker').selectpicker();

                $wrap.addClass('form-floating-bootstrap-select');
            });

            // 아직 걸리지 않은 selectpicker(manual 리피터는 초기화 전 템플릿으로 행을 만든다) — v3.2 재감사
            $(node).find('select.selectpicker').each(function () {
                if ($(this).closest('.bootstrap-select').length) return;
                const $wrap = $(this).closest('.form-floating');
                initSelectpicker($wrap.length ? $wrap : this);
                if ($wrap.length) $wrap.addClass('form-floating-bootstrap-select');
            });
        }

        // flatpickr
        if($(node).find('.flatpickr').length > 0){
            $(node).find('.flatpickr').each((k, node) => {
                setFlatpickr(node);
            });
        }
    });

    bindSelectpickerKeyEvents();

    // data-btn-type event
    $('[data-btn-type="dup_check"]').on('input', function(e) {
        const btnType = this.dataset.btnType;
        const btn = document.querySelector(`[data-rel-field="${this.name}"].btn-${dashed(btnType)}`);
        const hidden = this.closest('form').querySelector(`[name="${this.name}_unique"]`);
        if(hidden) hidden.value = '';
        if(this.hasAttribute('data-original-value')) {
            if(btn && this.getAttribute('data-original-value')) {
                if(this.value === this.getAttribute('data-original-value')){
                    hidden.value = 1;
                    btn.setAttribute('disabled', 'disabled');
                }else{
                    btn.removeAttribute('disabled');
                }
            }
        }else{
            if(this.value) {
                btn.removeAttribute('disabled');
            }else{
                btn.setAttribute('disabled', 'disabled');
            }
        }
    });

    // [data-show-if-field] value 에 따른 show hide 제어
    $('body').on('change', '[data-show-if-field]', function(e) {
        const target = $(e.target).data('show-if-field');
        const condition = $(e.target).data('show-if-value');
        if(condition == e.target.value) {
            $(e.target).closest('form').find(`.form-validation-unit:has([name="${target}"])`).removeClass('d-none');
        }else{
            $(e.target).closest('form').find(`.form-validation-unit:has([name="${target}"])`).addClass('d-none');
        }
    });

    $('body').on('input', 'input, textarea', function(e) {
        if($(this).attr('max')) {
            const max = parseInt(this.getAttribute('max'));
            if(max > 0 && this.value.length > max) {
                this.value = this.value.substring(0, max);
                $(this).siblings('.form-text').text(`${max}글자 이하 입력해주세요.`).removeClass('d-none').focus();
            }else{
                $(this).siblings('.form-text').addClass('d-none');
            }
        }

        if($(this).data('add-hypen')) {
            if(this.value.length >= 9) this.value = this.value.replace(/[^0-9]/g, "").replace(/^(\d{2,3})(\d{3,4})(\d{4})$/, `$1-$2-$3`);
        }

        if($(this).data('text-type')) {
            const type = $(this).data('text-type').split('|');
            var regex;
            if(type.includes('eng') && type.includes('num')) {
                regex = /[^0-9a-zA-Z]/g;
            } else if (type.includes('eng')) {
                regex = /[^a-zA-Z]/g;
            } else if (type.includes('num')) {
                regex = /[^0-9]/g;
            }
            this.value = this.value.replace(regex, "");
        }
    });

    // $('body').on('change', 'input, textarea, select', function(e) {
    //     if($(this).attr('minlength')) {
    //         const minlength = parseInt(this.getAttribute('minlength'));
    //         if(minlength > 0 && this.value.length < minlength) {
    //             $(this).siblings('.form-text').text(`${minlength}글자 이상 입력해주세요.`).removeClass('d-none').focus();
    //         }else{
    //             $(this).siblings('.form-text').addClass('d-none');
    //         }
    //     }
    //
    //     if($(this).data('dup-check')){
    //         let params;
    //         try {
    //             params = JSON.parse($(this).data('dup-check'))
    //         } catch (e) {
    //             params = JSON.parse($(this).data('dup-check').replace(/'/g, '"'));
    //         }
    //
    //         const value = $(this).val();
    //         const formText = $(this).siblings('.form-text');
    //         $.ajax({
    //             url: `${common.API_URI}/auth/dupCheck`,
    //             data: {key: params.key, value: value},
    //             method: 'get',
    //             dataType: 'json',
    //             success: function(json) {
    //                 console.log(json)
    //                 if(json.code === 2000) {
    //                     formText.addClass('d-none');
    //                 }else{
    //                     formText.text(json.msg).removeClass('d-none');
    //                 }
    //             },
    //             error: function(jqXHR, textStatus, errorThrown) {
    //                 let msg = getAjaxErrorMessage(jqXHR);
    //                 if(jqXHR.responseJSON.code === 4090 && param.title) msg = msg.replace('데이터가', Josa.r(param.title, '이/가'));
    //                 formText.text(msg).removeClass('d-none').focus();
    //             }
    //         });
    //     }
    // });
})
