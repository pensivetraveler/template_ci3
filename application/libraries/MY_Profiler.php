<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class MY_Profiler extends CI_Profiler
{
    protected array $excludes = [
        'config'
    ];

    function run()
    {
        $output = '<div id="codeigniter_profiler" style="clear:both;background-color:#fff;padding:10px;display: none;">';
        $fields_displayed = 0;

        foreach ($this->_available_sections as $section)
        {
            if ($this->{'_compile_'.$section} !== FALSE && !in_array($section, $this->excludes))
            {
                $func = '_compile_'.$section;
                $output .= $this->{$func}();
                $fields_displayed++;
            }
        }

        if ($fields_displayed === 0)
        {
            $output .= '<p style="border:1px solid #5a0099;padding:10px;margin:20px 0;background-color:#eee;">'
                .$this->CI->lang->line('profiler_no_profiles').'</p>';
        }

        $output = $output.'</div>';

        // CI 프로파일러의 보이기/숨기기는 인라인 onclick 이라 CSP 차단 모드에서 막힌다 → 대상 id 를 data 속성으로 옮기고
        // nonce 붙인 스크립트 하나가 처리한다 (빌더-111 에서 발견, 개발 환경 전용 화면)
        $output = preg_replace(
            '/onclick="var s=document\.getElementById\(\'([A-Za-z0-9_]+)\'\)\.style;[^"]*"/',
            'data-ci-profiler-toggle="$1"',
            $output
        );
        $nonce = function_exists('csp_nonce_attr') ? csp_nonce_attr() : '';
        $show = json_encode((string)$this->CI->lang->line('profiler_section_show'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $hide = json_encode((string)$this->CI->lang->line('profiler_section_hide'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $output .= '<script'.$nonce.'>document.addEventListener("click",function(e){var t=e.target.closest("[data-ci-profiler-toggle]");if(!t)return;'
            .'var s=document.getElementById(t.getAttribute("data-ci-profiler-toggle"));if(!s)return;var h=s.style.display==="none";'
            .'s.style.display=h?"":"none";t.textContent=h?'.$hide.':'.$show.';});</script>';

//        file_put_contents(FCPATH.'benchmark/profiler.php', $output);return '';
        return $output;
    }

    protected function _compile_memory_usage()
    {
        $output = "\n\n"
            .'<fieldset id="ci_profiler_memory_usage" style="border:1px solid #5a0099;padding:6px 10px 10px 10px;margin:20px 0 20px 0;background-color:#eee;">'
            ."\n"
            .'<legend style="color:#5a0099;">&nbsp;&nbsp;'.$this->CI->lang->line('profiler_memory_usage')."&nbsp;&nbsp;</legend>\n";
        if(($usage = memory_get_usage()) != '') {
            $output .= '<div style="color:#5a0099;font-weight:normal;padding:4px 0 4px 0;">'.number_format($usage).' bytes</div>';
            $output .= '<div style="color:#5a0099;font-weight:normal;padding:4px 0 4px 0;">'.number_format(memory_get_peak_usage()).' bytes (peak)</div>';
        }else{
            $output .= '<div style="color:#5a0099;font-weight:normal;padding:4px 0 4px 0;">'.$this->CI->lang->line('profiler_no_memory').'</div>';
        }
        $output .= '</fieldset>';
        return $output;
    }
}