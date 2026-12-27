# API 확장 지점 (hooks)

builder API 컨트롤러(`application/controllers/api/*.php`)는 설정(form/list/view config)과 모델 정의만으로 목록·상세·등록·수정·삭제를 처리한다. 커스텀 동작은 부모 클래스의 공통 메서드 몇 개("hook")를 오버라이드해서 넣는다.
이 문서는 "X 동작이 필요할 때 어떤 메서드를 오버라이드하고, 언제 불리며, 무엇을 받고 무엇을 돌려줘야 하며, `parent::`를 불러야 하는가"에 답하기 위한 레퍼런스다. 기준은 `v3` 브랜치 코드다.
관련 문서: 검증 규칙은 [form.md](form.md), 목록·필터·내보내기는 [list-filter.md](list-filter.md), 상세보기·엑셀 가져오기는 [view-excel.md](view-excel.md), 라우트·메서드 설정은 [route-method-nav.md](route-method-nav.md).

**목차**

1. [최소 컨트롤러와 모델](#1-최소-컨트롤러와-모델)
2. [클래스 계층과 3개 층](#2-클래스-계층과-3개-층)
3. [요청별 호출 순서](#3-요청별-호출-순서)
4. [Hook 레퍼런스](#4-hook-레퍼런스)
5. [자주 쓰는 패턴](#5-자주-쓰는-패턴)
6. [공통 모델 메서드](#6-공통-모델-메서드)
7. [상태 변수](#7-상태-변수)
8. [엔드포인트 기능 설정 (api_method_config)](#8-엔드포인트-기능-설정-api_method_config)

---

## 1. 최소 컨트롤러와 모델

### 1-1. API 컨트롤러

엔티티 하나에 필요한 최소 코드다(`application/controllers/api/Companies.php`).

```php
require_once __DIR__.'/Common.php';

class Companies extends Common
{
    function __construct()
    {
        parent::__construct();                          // 1. 반드시 먼저

        $this->routeTitle = '업체';                      // 2. 사용자 로그 문구에 쓰임

        $this->validateModel('Model_Company', 'Model'); // 3. 주 모델은 반드시 별칭 'Model'

        $this->setProperties($this->Model);             // 4. 식별자·파일 목록·config 로드
    }
}
```

| 단계 | 역할 | 빠뜨리면 |
|---|---|---|
| `parent::__construct()` | builder config 로드, `flag` 결정, `Model_User_Logs` 로드 | 아무것도 동작하지 않음 |
| `routeTitle` | `loggingUserlog()` 메시지의 대상 이름("업체 데이터를 등록했습니다") | 로그 문구에 대상 이름이 빠짐 |
| `validateModel($model, $name)` | `load->model()` 후 `Model_Common::validateModelDefinition()`으로 모델 정의를 검사한다. 어긋나면 500 `MODEL_DATA_NOT_COINCIDENCE`(`diffList` 포함)로 응답 | `load->model()`을 써도 동작은 하지만 정의 오류를 못 잡는다(Users, MenuAuth 등은 `load->model()` 사용) |
| `setProperties($this->Model)` | `identifier`, `fileList`, `primaryKeyList`, `uniqueKeyList`를 복사하고, GET/POST이면 `list_/form_/view_{class}_config`를 읽어 `listConfig/formConfig/viewConfig`를 채운다 | 검증 규칙, 중복검사, 파일 처리가 모두 빠짐 |

선택 항목:

- `$this->defaultList = ['field' => 값, ...]`: POST/PUT에서 **요청에 없는 필드**(`isset` 기준)를 채우는 기본값이다. 목록 조건이 아니다. `Model_Parent`의 필수 컬럼(`user_cd`, `del_yn` 등)을 채우는 데 주로 쓴다(`Administrators`, `Partners`).
- 보조 모델: `$this->validateModel('Model_Company')`처럼 별칭 없이 로드하면 `$this->Model_Company`로 쓴다. `Model_Common`, `Model_User`, `Model_File`, `Model_Sys_Code`, `Model_Menu`, `Model_Menu_Auth` 등은 autoload(`config/{env}/autoload.php`)되어 있다.
- 접근 제한: `if($this->flag !== 'admin') show_404();`(SysCode, MenuAuth). `flag`는 URL 첫 세그먼트라서 보안 장치가 아니다(4-주의 참고).

bizsoft의 `Domains.php`(18줄)도 같은 모양이다. 단 거기서는 `validateModel('Model_Company', 'Model')`로 도메인 컨트롤러에 업체 모델을 연결하고 있어 복사 시 모델명을 확인해야 한다.

### 1-2. admin 화면 컨트롤러 짝

API만 있으면 화면이 없다. 같은 클래스명으로 `application/controllers/admin/{Class}.php`를 두고 API URI를 넘긴다(`admin/Companies.php`).

```php
class Companies extends Common   // admin/Common → MY_Builder_WEB
{
    public function __construct()
    {
        parent::__construct();
        $this->titleList[] = 'Companies Management';
        $this->addJsVars([
            'API_URI' => $this->apiUri.'companies',   // → /admin/api/companies
            'API_PARAMS' => [],                       // GET 목록 요청에 붙어 where 조건이 됨
        ]);
    }
}
```

- 라우트·메서드·메뉴 등록은 [route-method-nav.md](route-method-nav.md).
- config 이름: WEB·API 모두 `builder_config_name(class)`(snake 형태)를 쓴다. 예: `partnerAuth` → `form_partner_auth_config`. API는 `resourceConfig`를 모르므로 WEB에서 다른 이름을 빌려 쓰면 `$formConfigName` 등을 지정한다([form.md](form.md) 1-1).
- URL: `custom_routes.php`가 `/{platform}/api/{class}/{num}` → `api/{class}/index/{num}`, `/{platform}/api/{class}/{seg}` → `api/{class}/{seg}`로 보낸다. `{seg}_get` 같은 메서드가 없으면 `RestController::_remap()`이 `index_get($seg)`로 넘기므로 문자열 키(`USR001`)도 key로 들어온다.

### 1-3. 모델 프로퍼티

모델은 `Model_Common`(→ `MY_Model`)을 상속하고 프로퍼티만 선언한다(`Model_User.php`, `Model_Administrator.php`).

| 프로퍼티 | 타입 / 기본값 | 의미 | builder에서 쓰는 곳 |
|---|---|---|---|
| `table` | string | 테이블명(prefix 제외) | 모든 쿼리 |
| `identifier` | string `''` | 단일 식별 컬럼. `isAutoIncrement`인데 비어 있으면 생성자가 `primaryKeyList[0]`으로 채움 | `checkIdentifierExist()`, `addData()`(insert id 기록), `setModData()`, `makeDeleteIdData()`, `checkDuplicate()` |
| `primaryKeyList` | array `[]` | PK 컬럼. AI 모델은 정확히 1개여야 함 | non-AI 모델의 식별(GET 파라미터), `beforeAdd()` 중복 확인 |
| `uniqueKeyList` | array `[]` | 고유값 컬럼 | `checkUniqueExist()`(409), non-AI 수정 시 where |
| `foreignKeyList` | array `[]` | `['col' => ['table'=>, 'column'=>, 'model'=>]]` | `applyForeignKeyValues()`, `getGeneratedForeignKeyFields()`(부모-자식 저장) |
| `notNullList` | array | 필수 컬럼 | `validateManually()`(POST만), `setData()` 허용 컬럼, int 기본값 0 |
| `nullList` | array | 선택 컬럼 | `setData()` 허용 컬럼 |
| `strList` | array | 문자열 컬럼 | `setData()`에서 빈 값 → `''`, 검색 `like`(필드 미지정 시 요청 경로는 허용 목록에 든 strList 칸만 OR) |
| `intList` | array | 정수 컬럼 | `setData()`에서 `(int)` 변환 |
| `fileList` | array | 파일 id 컬럼 | `uploadFileInList()`(POST), `transformView()`가 파일 DTO 배열로 치환 |
| `isAutoIncrement` | bool `false` | AI 여부 | 식별 방식, insert id 반환 |
| `isDelYn` | bool `false` | `del_yn` 사용 | 조회 시 `del_yn='N'` 자동 조건, `delData()` soft delete |
| `isUseYn` | bool `false` | `use_yn` 사용 | 조회 시 where에 `use_yn` 키가 없으면 `use_yn='Y'` 자동 조건 |
| `useDelYnAsBase` / `useUseYnAsBase` | bool `true` | 위 자동 조건을 끌 때 `false` | `MY_Model::where()` |
| `isCreatedDt` / `isCreatedId` | bool `false` | insert 시 `created_dt` / `created_id`(세션 `user_id`, 없으면 1) 자동 기록 | `Model_Common::getValidSetData()` |
| `isUpdatedDt` | bool `false` | update 시 `updated_dt` 자동 기록. **`isUpdatedId`는 없다** — `updated_id`는 `isCreatedId`를 따른다 | 같음 |
| `filteringDateColumn` | string | 날짜 필터 대상. `isCreatedDt`면 기본 `created_dt` | `setFilterDate()` |
| `defaultOrderBy` | array | `['col' => 'ASC']`. 조회에 `orderBy`가 없을 때 기본 정렬(없으면 AI identifier DESC → `created_dt` DESC) | `MY_Model::orderBy()` |

`validateModelDefinition()` 규칙: `notNullList ∩ nullList = ∅`, (notNull+null+del_yn/use_yn) 컬럼 집합 = (str+int+file+del_yn/use_yn) 집합, identifier/PK/unique/FK 컬럼이 모두 컬럼 목록에 있을 것, AI면 PK 1개이고 identifier가 그 안에 있을 것. `created_*`, `updated_*`, `del_yn`, `use_yn`은 플래그로 처리하므로 목록에 넣지 않아도 된다(`Model_User`처럼 `del_yn`을 notNull에 넣으면 strList에도 넣어야 한다).

조회에 join이 필요하면 모델에서 `getList/getData/getCnt`를 오버라이드해 `$dto['join'][]`을 붙인다(`Model_Administrator`). 이때 셋 모두 같은 join을 넣어야 count와 목록 조건이 맞는다.

> **주의**
> - 주 모델 별칭은 반드시 `'Model'`이다. 부모·자식 모델은 `'Model_Parent'`, `'Model_Child'`(5-7).
> - `setProperties()`는 모델을 로드한 **뒤**에 부른다. GET/POST/PUT/PATCH에서 config를 읽는다(DELETE에서는 `formConfig`가 빈 배열). PATCH는 본문에 있는 필드의 rules만 검증한다(`validatePatchFormRules()`).
> - non-AI 모델(복합 PK)은 URL의 key를 쓰지 않고 **PK 컬럼을 GET 파라미터로만** 식별한다(3-6).
> - join select `'*'`나 기본 select에는 `password`, `user_api_key`도 포함되어 그대로 응답된다. 응답에서 빼려면 `transformView()`에서 `unset`한다.

---

## 2. 클래스 계층과 3개 층

```
CI_Controller
 └ MY_Controller                 response()/setResponseData(), getOptions(), getCodeName(), uploader(), delFileData()
   └ RestController              (libraries) _remap(): {method}_{http} 디스패치, 인증, response() 원형
     └ MY_Controller_API         index_{get,post,put,patch,delete} → handleX → beforeX/afterX, response()(exit), responseError(), validateModel()
       └ MY_Builder_API          builder CRUD 파이프라인, 검증, 업로드, 응답 가공, 내보내기/엑셀, 공통 엔드포인트
         └ api/Common            apiRoute, beforeList(페이징), transformView(공통 필드), transformViewByMode, sendEmail
           └ api/{Entity}        엔티티 컨트롤러 (hook 오버라이드)
```

hook은 성격에 따라 세 층으로 나뉜다.

| 층 | 메서드 | 하는 일 | 오버라이드 시점 |
|---|---|---|---|
| HTTP 층 | `beforeGet/Post/Put/Patch/Delete`, `afterGet/Post/Put/Patch/Delete` | 요청 바디·쿼리 파싱, 식별자(`idData`) 결정, 기본값·검증·중복검사·업로드, list/view/add/modify/remove 분기 | 요청 데이터를 검증 **전후로** 바꾸거나, 요청 단계에서 거절할 때 |
| CRUD 층 | `list`/`view`/`add`/`modify`/`remove` 각각의 `beforeX → executeX → afterX` | 조회 조건 조립, DB 실행, 후처리와 응답 | 조회 조건·저장 흐름·연관 데이터 처리 |
| 응답 가공 층 | `transformList`, `transformView`, `transformViewByMode`, `beforeResponse`, `loggingUserlog` | 행 단위 가공, 옵션 변환, 사용자 로그 | 응답에 계산 필드 추가, 로그 정책 변경 |

`MY_Controller_API`의 기본 `beforeX/afterX`는 바디를 읽어 그대로 돌려주는 echo 동작이다. builder 엔티티는 `MY_Builder_API`가 이를 덮어쓴 버전을 쓴다.

---

## 3. 요청별 호출 순서

표기: `★` = 엔티티에서 오버라이드할 수 있는 hook. `→ exit`는 `response()`가 출력 후 `exit`한다는 뜻이다(이후 코드는 실행되지 않는다).

### 3-1. 공통 진입

```
HTTP 요청 /admin/api/{class}[/{key}|/{action}]
MY_Builder_API::_remap()          $this->mode ← GET _mode, $this->submode ← GET _submode, apiBaseUri/apiUri 설정
 └ RestController::_remap()       {seg}_{http} 메서드가 있으면 그것(예: options_get, checkDuplicate_get)
                                  없으면 index_{http}($seg). 세션 user_id가 없으면 401 → exit
```

`$this->mode`는 `_remap()`에서 채워지므로 **생성자 안에서는 항상 `''`**다. 또 GET 쿼리에서만 읽으므로 폼 POST 바디의 `_mode`는 반영되지 않는다.

### 3-2. GET 목록

```
index_get($key=0) → handleGet($key)
 ├ ★beforeGet($key, $strict=false)
 │    MY_Controller_API: $data = input->get()
 │    checkIdentifierExist($key) → $this->idData           (3-6)
 │    reformat_get_data($data, exceptValidateKeys) → ['where'=>…, 'filter'=>…, 'select'=>…, 'render'=>…]
 │    return [$key, $data]
 └ afterGet($key, $data)          Model 프로퍼티 없으면 500. idData가 비어 있으면 list(), 있으면 view()
    └ list($data, $isResponse=true)
       ├ ★beforeList($data)       api/Common: format=datatable|log 이면 extraFields(draw, recordsTotal, recordsFiltered)
       │                          계산 후 data['limit']=['limit'=>n,'offset'=>pageNo*n]. data['extraFields'] 설정
       ├ ★executeList($data, $model=null)
       │    $list = Model->getList($data['select'] ?? [], $data)
       │    $data['list'] = ★transformList($list)  → 행마다 ★transformView($row)   (3-7)
       └ afterList($data, $isResponse)
            $isResponse=false 이면 $data 반환(응답 없음)
            ★beforeResponse($data, true)   _mode=option 이면 list → 옵션 맵(list 가 있을 때만). 사용자 로그는 GET + _mode=option 만 건너뜀
            response(DATA_RETRIEVED, data=$data['list'], extra=$data['extraFields']) → exit
```

### 3-3. GET 상세

```
handleGet($key) → ★beforeGet (idData 채워짐) → afterGet → view($key, $data)
 ├ ★beforeView($key, $data)       checkDataExist(['where'=>idData]) 없으면 DATA_NOT_EXIST(404) → exit
 ├ ★executeView($key, $data)      $row = Model->getDataWhere([], $this->idData)   ($data의 where는 쓰지 않음)
 │                                $data['view'] = ★transformView($row)
 └ afterView($key, $data)         ★beforeResponse($data, true)
                                  response(view ? DATA_RETRIEVED : DATA_NOT_EXIST, data=view) → exit
```

응답의 `data`는 `setResponseData()`가 객체를 배열로 감싸므로 `[ {row} ]` 형태다.

### 3-4. POST (등록 / 수정)

프론트 폼은 등록·수정 모두 POST로 보낸다. 수정이면 URL에 식별자가 붙는다([form.md](form.md) 11-3).

```
index_post($key=0) → handlePost($key)
 ├ ★beforePost($key, $model=null)
 │    MY_Controller_API: $data = input->post()
 │    checkIdentifierExist($key) → idData
 │    defaultList: isset 아닌 필드에 기본값
 │    validateFormRules(formConfig) 한 번, 실패 시 422
 │    validateOptionValues($data, true)  선택지에 없는 값 422. 수정이면 지금 저장된 값은 통과
 │    getModelPipeline() 순서(Model_Parent → Model → Model_Child) 중 존재하는 모델마다:
 │       validate($data, $model)   = validateManually(notNullList) 실패 시 400 EMPTY_REQUIRED_DATA
 │                                   (앞 모델이 생성할 FK 컬럼은 필수 검사 제외)
 │       checkUniqueExist($data, $model)  중복이면 409 DATA_ALREADY_EXIST
 │    count($this->fileList) > 0 이면 uploadFileInList($data)  → $data[field] = file_id (실패 시 500)
 │    return [$key, $data]
 └ afterPost($key, $data)         idData 있으면 modify($key, $data, true), 없으면 add($data, false)

add($dto, $bool=false)
 ├ ★beforeAdd($dto, $model=null)  non-AI + PK 모델: PK+unique 값으로 idData 구성, 이미 있으면 DATA_ALREADY_EXIST(409) → exit
 ├ ★executeAdd($dto, $bool, $model=null)
 │    $model=null 이면 Model_Parent → Model → Model_Child 순서로 존재하는 모델마다:
 │       applyForeignKeyValues($dto, $m)   빈 FK 컬럼을 dto[fk.column] 값으로 채움
 │       $params = setData($dto, $m)       컬럼만 남김, trim, int 변환, password 해시, checkbox join
 │       $params = addData($params, $bool, $m)   INSERT. AI면 insert id → params[identifier], idData[identifier]
 │       $dto = array_merge($dto, $params)
 │    $model 지정 시 그 모델 하나만 (반환값은 setData를 거친 컬럼 배열)
 └ ★afterAdd($dto)                beforeResponse($dto) (반환값 무시, 로그만)
                                  response(DATA_CREATED, data=idData, 201) → exit

modify($key, $dto, $bool=true)
 ├ ★beforeModify($key, $dto)      기본 동작 없음(그대로 반환)
 ├ ★executeModify($key, $dto, $bool, $model=null)
 │    $model=null 이면 각 모델마다 setModData($dto, $m) → [$set, $where]
 │      메인 Model은 $where를 $this->idData(URL·쿼리로 확인한 식별자)로 바꿈
 │      Model_Parent·Model_Child 가 있으면 메인 행(getDeleteBaseRow, 모델 join 포함)을 읽어 그 행의 값으로 $where 를 만듦
 │       (makeDeleteIdData: AI면 [identifier => 행 값], 아니면 PK 값들) ← 바디의 식별자는 쓰지 않음
 │      checkModifyIdData($where, $m): 식별자가 빠지면 400 → $set에서 식별자·앞 모델 FK 컬럼 제거 → modData($set, $where, $bool, $m)
 │      이 표에 바꿀 값이 없으면 건너뜀
 │    $model 지정 시 setData 후 modData($dto, $this->idData, …)
 │    반환: $model=null 이면 입력 $dto 그대로(폼의 비컬럼 필드 포함)
 └ ★afterModify($key, $dto)       beforeResponse($dto) (반환값 무시)
                                  response(DATA_EDITED, data=idData) → exit
```

### 3-5. PUT / PATCH / DELETE

```
PUT    index_put → handlePut
        ★beforePut($key)   beforePost와 같다. 단 바디는 input->put()(urlencoded 또는 JSON), 업로드 없음
        afterPut           idData 있으면 modify(), 없으면 add()

PATCH  index_patch → handlePatch
        ★beforePatch($key) checkIdentifierExist($key) 후 input->patch(). 보낸 필드만 form 규칙(validatePatchFormRules)과
                           선택지(validateOptionValues, 저장된 값은 통과)를 본다(422). 기본값·notNullList·중복검사·업로드 없음
        afterPatch         modify($key, $data, true)  (목록 인라인 토글 등)

DELETE index_delete → handleDelete
        ★beforeDelete($key) checkIdentifierExist($key). $data = DELETE 바디(urlencoded 또는 JSON, 보통 [])
        afterDelete         remove($key, $data, true)

remove($key, $data, $bool=true)
 ├ ★beforeRemove($key, $data)     기본 동작 없음
 ├ ★executeRemove($key, $data, $bool)
 │    $base = getDeleteBaseRow()   idData 비면 EMPTY_REQUIRED_KEY(400), 행 없으면 DATA_NOT_EXIST → exit
 │                                 = Model->getDataWhere([], idData) (모델의 join 포함)
 │    getModelPipeline() 역순(Model_Child → Model → Model_Parent)마다:
 │       where = makeDeleteIdData($m, $base)   AI면 [identifier => base->identifier], 아니면 PK 값들
 │       $m->delData(where, $bool)              isDelYn이면 del_yn='Y'(soft), 아니면 DELETE
 └ ★afterRemove($key, $data)      beforeResponse($data) → response(DATA_DELETED) → exit
```

### 3-6. 식별자 결정 (`checkIdentifierExist`)

| 모델 | idData | 비고 |
|---|---|---|
| `isAutoIncrement` | `[identifier => $key ?: GET[identifier]]` | key가 0/빈 값이면 GET 파라미터를 본다. 숫자가 아니면 404 |
| non-AI + `primaryKeyList` 하나 + URL key | `[pk => $key]` | 행이 있으면 저장된 키 값으로 바꿔 쓴다(`useStoredKeyValues`) |
| non-AI + `primaryKeyList` (복합 키이거나 URL key 가 없을 때) | PK 컬럼을 **모두** GET에서 찾으면 `[pk => 값, …]`, 일부만 있으면 `[]` | 복합 키는 URL key를 쓰지 않는다. `$strict=true`면 일부만 있을 때 500 |
| 둘 다 아님 | `[]` | |

`idData`는 GET에서 list/view 분기, POST/PUT에서 add/modify 분기, 응답 `data`, 삭제 대상 조회에 쓰인다.

### 3-7. 행 가공 순서 (`transformView`)

엔티티 → `api/Common` → `MY_Builder_API` 순으로 호출되지만, 실제 처리 순서는 각 클래스가 `parent::transformView()`를 앞에서 부르느냐 뒤에서 부르느냐로 정해진다. 부모 쪽 처리 내용:

1. `MY_Builder_API::transformView()`: GET `_mode`가 `list`/`view`면 `transTargetKeys`의 값을 옵션 텍스트로 치환(`_label=1`이면 `{필드}_label` 추가). `hiddenResponseFields`(password 등)를 뺀다. `fileList` 컬럼을 `Model_File` 행 배열로 치환(`'0'`이나 없는 파일은 `null`).
2. `api/Common::transformView()`: `0000-00-00` → `''`, `recent_dt`(updated_dt 우선) 추가, `created_id`/`updated_id`를 **사용자 로그인 id 문자열로 덮어씀**, 마지막에 `transformViewByMode()`.
3. `api/Common::transformViewByMode()`: `$this->mode === 'form'`이면 select2 multiple 필드를 `explode(',')`.

> **주의**
> - `beforePost()`에서 parent 이후에 바꾼 값은 검증·중복검사를 거치지 않는다. 검증 대상이 되어야 하면 parent 호출 전에 `$_POST`를 바꾸거나 `beforeAdd/beforeModify`에서 직접 검사한다.
> - 기본 `executeModify()`는 메인 `Model`의 수정 대상을 `$this->idData`(URL·쿼리로 확인한 식별자)로 정한다. 부모·자식 모델은 바디가 아니라 메인 행(`getDeleteBaseRow()`)의 값으로 정한다(3-4). 식별자가 하나라도 빠지면 `checkModifyIdData()`가 400으로 멈추고, 모델 단에서도 `Model_Common::validateWhereCondition()`이 빈 WHERE의 수정·삭제를 거부한다.
> - `afterAdd/afterModify/afterRemove`가 부르는 `beforeResponse()`의 반환값은 버려진다. 응답 data는 `idData`로 고정이다.
> - 바디는 `getRequestBody()`가 읽는다. `Content-Type: application/json`이면 JSON 바디, 아니면 form 값(POST는 `$_POST`, PUT/PATCH/DELETE는 urlencoded)이다. DELETE의 `$data`는 바디를 보낼 때만 채워진다.
> - 쓰기 요청 하나가 한 트랜잭션이다(8장 "요청 트랜잭션"). `afterAdd/afterModify`에서 4xx·5xx로 응답하면 앞서 저장한 행도 되돌아간다. 올린 파일은 되돌리지 못한다.

---

## 4. Hook 레퍼런스

"parent" 열: **필수** = 부르지 않으면 기본 기능이 빠진다. **선택** = 기본 동작이 없거나 대체가 목적일 때만 생략. **마지막** = 자기 처리 후 마지막 줄에서 호출(부모가 응답하고 exit하므로).
"빈도" 열: 엔티티 컨트롤러에서 오버라이드한 파일 수(템플릿 / bizsoft_dev).

### 4-1. HTTP 층

| 메서드 | 호출 시점 | 인자 | 반환 / 효과 | parent | 빈도 |
|---|---|---|---|---|---|
| `beforeGet($key = 0, $strict = false)` | GET 진입 직후 | URL key | `[$key, $data]`. `$data`는 `reformat_get_data()` 결과(`where`, `filter`, `select`, `render`) | **필수**(앞에서). idData 설정과 조건 변환을 함 | 2 / 2 |
| `afterGet($key, $data)` | beforeGet 직후 | | idData 유무로 `view()`/`list()` 분기 | 대체 목적일 때만 생략 | 0 / 0 |
| `beforePost($key = 0, $model = null)` | POST 진입 직후 | URL key (`$model`은 무시됨) | `[$key, $data]`. 기본값·검증·중복검사·업로드 완료된 바디 | **필수**(앞에서) | 2 / 3 |
| `afterPost($key, $data)` | beforePost 직후 | | idData 있으면 `modify(…, true)`, 없으면 `add(…, false)` | 거의 오버라이드 안 함 | 0 / 0 |
| `beforePut($key = 0, $model = null)` | PUT 진입 직후 | | beforePost와 같음(업로드 없음) | **필수** | 1 / 1 |
| `beforePatch($key = 0, $model = null)` | PATCH 진입 직후 | | `[$key, $data]`. idData만 설정, 검증 없음 | **필수** | 0 / 0 |
| `beforeDelete($key = 0)` | DELETE 진입 직후 | | `[$key, []]`. idData 설정 | **필수** | 0 / 0 |
| `afterPut` / `afterPatch` / `afterDelete` | 각 before 직후 | | modify/add/remove로 분기 | 거의 오버라이드 안 함 | 0 / 0 |
| `index_get($key = 0)` 등 | `_remap()` 디스패치 | | 파이프라인 전체를 버리고 직접 응답 | 생략(완전 대체) | 0 / 2 |

### 4-2. CRUD 층

| 메서드 | 호출 시점 | 인자 | 반환 / 효과 | parent | 빈도 |
|---|---|---|---|---|---|
| `beforeList($data)` | `list()` 첫 단계 | beforeGet의 `$data` | 조건이 추가된 `$data`(array). `where`, `whereIn`, `whereNot`, `like`, `orderBy`, `join`, `filter`, `limit` 키를 쓸 수 있다(6-2) | **필수**. `api/Common` 쪽이 페이징·count를 함. 조건은 parent **호출 전에** 넣어야 count에도 반영됨 | 7 / 9 |
| `executeList($data, $model = null)` | beforeList 다음 | | `$data`에 `'list'`(가공된 행 배열)를 넣어 반환 | 선택. 대체하면 `$data['list'] = $this->transformList($rows)`를 직접 넣어야 함 | 3 / 4 |
| `afterList($data, $isResponse = true)` | executeList 다음 | | `$isResponse=false`면 `$data` 반환, 아니면 응답 후 exit | 거의 오버라이드 안 함 | 0 / 1 |
| `beforeView($key, $data)` | `view()` 첫 단계 | | `[$key, $data]`. 기본: 행 없으면 404 | **필수**(존재 확인) | 0 / 0 |
| `executeView($key, $data)` | beforeView 다음 | | `[$key, $data]`, `$data['view']`에 가공된 행 | 선택 | 0 / 0 |
| `afterView($key, $data, $isResponse = true)` | executeView 다음 | | 응답 후 exit | 거의 오버라이드 안 함 | 0 / 0 |
| `beforeAdd($dto, $model = null)` | `add()` 첫 단계(검증 완료 후) | 바디 dto | 수정된 `$dto`. 기본: non-AI PK 중복 시 409 | **필수**. `$dto = parent::beforeAdd($dto, $model);` 형태 권장 | 2 / 4 |
| `executeAdd($dto, $bool, $model = null)` | beforeAdd 다음 | `$bool=false`(insert id를 받음) | 생성 id가 병합된 `$dto` | 선택. 보통 parent 호출 후 추가 작업 | 2 / 3 |
| `afterAdd($dto)` | executeAdd 다음 | 생성 id가 들어간 dto(비컬럼 필드 포함) | 응답 후 exit | **마지막** | 0 / 3 |
| `beforeModify($key, $dto)` | `modify()` 첫 단계 | URL key, 바디 dto | 수정된 `$dto` | 선택(기본 동작 없음). 관례상 `return parent::beforeModify($key, $dto);` | 2 / 3 |
| `executeModify($key, $dto, $bool, $model = null)` | beforeModify 다음 | `$bool=true` | `$dto` | 선택. 오버라이드할 때도 `checkModifyIdData()`로 식별자를 확인한다(3-4) | 4 / 4 |
| `afterModify($key, $dto)` | executeModify 다음 | 입력 dto | 응답 후 exit | **마지막** | 4 / 6 |
| `beforeRemove($key, $data = [])` | `remove()` 첫 단계 | `$data`는 DELETE 바디(보통 `[]`). 대상 행은 `getDeleteBaseRow()` | `$data` | 선택. 삭제 거부는 여기서 `response()` | 1 / 3 |
| `executeRemove($key, $data, $bool)` | beforeRemove 다음 | | `$data` | 선택. 보통 parent 후 정렬 재계산 등 | 2 / 2 |
| `afterRemove($key, $data = [])` | executeRemove 다음 | | 응답 후 exit | **마지막** | 0 / 3 |

### 4-3. 응답 가공 층

| 메서드 | 호출 시점 | 인자 | 반환 / 효과 | parent | 빈도 |
|---|---|---|---|---|---|
| `transformList($list)` | executeList 안 | 행 객체 배열 | 배열. 기본: 행마다 `transformView()` | 선택. 목록 전체를 보고 가공할 때(예: 한 번에 조회) | 1 / 1 |
| `transformView($data)` | 목록 행마다, 상세 1회, 내보내기 행마다 | stdClass 행 | stdClass(`: object` 반환 타입) | **필수**. 앞/뒤 위치에 따라 보는 값이 다름(3-7) | 7 / 13 |
| `transformViewByMode($data)` | `api/Common::transformView()` 마지막 | | stdClass | 선택. `$this->mode`별 분기를 따로 두고 싶을 때 | 0 / 0 |
| `beforeResponse($data, $isFetch = false)` | list/view 응답 직전(`$isFetch=true`), add/modify/remove 응답 직전(`false`) | | list/view에서만 반환값이 응답에 쓰임 | **필수**. 생략하면 사용자 로그와 `_mode=option` 변환이 빠짐 | 1 / 1 |
| `loggingUserlog()` | beforeResponse 안 | | `Model_User_Logs`에 insert. 운영 환경에서 sys admin은 건너뜀 | 로그 정책을 바꿀 때 대체 | 0 / 0 |

### 4-4. 보조 메서드 (필요할 때 오버라이드하거나 hook 안에서 호출)

| 메서드 | 용도 | 비고 |
|---|---|---|
| `setData($data, $model = null)` | 저장 직전 정규화: 모델 컬럼만 남김, 공백 압축·trim, `strList` 빈 값 `''`, `intList` `(int)`, `gender` 대문자, `password` 해시(빈 값이면 제외), checkbox 배열 join, onoff 미전송 시 `'N'` | 필드별 규칙을 추가하려면 parent 결과에 덧붙인다 |
| `setModData($data, $model = null)` | `setData` + 바디 기준 수정 where 계산 | 3-4 참고 |
| `checkModifyIdData($idData, $model)` | 수정 where가 식별자(AI면 identifier, 아니면 primaryKeyList 전체)를 모두 갖췄는지 확인, 아니면 400 | 3-4 참고 |
| `validate($data, $model, $validate, $configName, $exceptRequiredKeys)` | 폼 규칙 + 필수값 검사. 다른 config로 검사할 때 직접 호출 | 실패 시 응답 후 exit |
| `validateFormRules($configName = '', $data = [])` | `form_*_config` 규칙 검사(422) | [form.md](form.md) 9-2 |
| `validateOptionValues($data, $allowStored = false)` | 선택형 필드 값이 선택지에 있는지, 레코드 고르기 칸의 행이 있는지(422). beforePost·beforePut·beforePatch 가 부름 | [form.md](form.md) 6-3 |
| `checkUniqueExist($dto, $model)` / `checkDuplicate($unique, $model, $dto, $isIncludeDeleted)` | 고유값 검사 | 409로 응답 |
| `checkDataExist($data, $model, $exit)` / `checkCnt()` | `getCnt() > 0` | `$data`는 `['where'=>…]` 형태 |
| `uploadFileInList($dto, $model)` | `model->fileList` 기준 업로드 → file_id | 업로드 설정 탐색은 [form.md](form.md) 10장 |
| `getModelPipeline()` | 부모-자식 모델 순서(`['Model_Parent','Model','Model_Child']`) | `executeAdd`·`executeModify`·`executeRemove`(역순)가 이 순서를 쓴다 |
| `reorderList($sortColumn, $idColumn, $cateColumn, $addCondition, $target, $model)` | 정렬 컬럼 재번호 (BuilderCommonTrait) | Categories, SysCode |
| `validateExcelData($data)` | 엑셀 업로드 행 검증 | [view-excel.md](view-excel.md) Part 2 |
| `getExportsConfig/Header/DataTypes/DataSource/Dataset`, `addExtraDataset`, `prepareExcel`, `setExcelSheetStyle` | `prepareExports_get` 내보내기 | [list-filter.md](list-filter.md) 4-6 |

### 4-5. 공통 엔드포인트 (`MY_Builder_API`)

| 엔드포인트 | 동작 |
|---|---|
| `GET {api}/options?_mode=option&render[id]=&render[text]=` | `options_get()` → GET 목록 파이프라인(식별자가 있어도 단건으로 가지 않음) → `beforeResponse()`가 `[id => text]` 맵으로 변환. `MenuList`는 완전히 대체 |
| `GET {api}/checkDuplicate?field=&value=` | `checkDuplicate()` → `DATA_ALREADY_EXIST` / `DATA_AVAILABLE` (둘 다 HTTP 409/200). `field` 는 Model·Model_Parent·Model_Child 의 `uniqueKeyList` 와 form 의 `subtype unique` 칸만, 그 밖은 400 |
| `POST {api}/duplicate/{id}` | 행 복제(파일 칸은 비움, 권한 자리 create, 데이터 범위 검사) |
| `GET {api}/isMyData/{key}` | `created_id`가 세션 사용자인지 확인 |
| `GET {api}/getMethodList?class=` | admin flag에서만. route config의 메서드 목록 |
| `GET {api}/prepareExports?exportType=csv\|xlsx`, `GET {api}/downloadExports?filename=` | 내보내기 → [list-filter.md](list-filter.md) |
| `GET {api}/widgetData?source=&start=&end=` | 달력·차트·통계 카드 블록의 데이터. 권한 자리 `read`, 목록과 같은 행 조건 → [components.md](components.md) 7-10·7-11 |
| `POST {api}/validateExcel`, `POST {api}/uploadExcel` | 엑셀 가져오기 → [view-excel.md](view-excel.md) |
| `PATCH {api}/deleteFile/{id}?type=` (body `file_id`) | 그 행의 파일 칸에 있는 파일만 `delFileData()`로 파일 행과 스토리지 삭제. 별도 표 첨부는 엔티티의 `deleteOtherFile()`. 데이터 범위·`$checkOwner` 검사 대상 |
| `PATCH {api}/reorder/{id}?type=` (body `file_ids`) | 첨부 순서. 저장은 엔티티의 `reorderFiles()`(예: Articles). 데이터 범위·`$checkOwner` 검사 대상 |
| `PATCH {api}/deleteRepeater/{id}` | 폼의 저장된 반복 줄 삭제(본문은 그 줄의 칸). 엔티티에서 구현한다. 구현하지 않으면 400. 데이터 범위는 주소의 행만 보므로, 본문의 줄이 그 행에 속하는지(줄 식별자와 행 식별자를 함께 조건으로) 확인하고 지운다. `$checkOwner` 엔티티는 `checkOwnerTarget()` 도 부른다 |

엔티티 전용 엔드포인트는 `{name}_{http}` 메서드를 추가하면 된다(`MenuList::saveAll_post`, `Logs::userAccess_get`).

> **주의**
> - `beforeList()`에서 parent **이후**에 넣은 where는 `recordsTotal/recordsFiltered` count에 반영되지 않는다(`orderBy`는 상관없음).
> - `beforeResponse()`를 오버라이드하고 parent를 부르지 않으면 사용자 로그가 남지 않는다(`MenuList`).
> - 저장·검증·삭제 모두 `getModelPipeline()` 순서를 따른다(삭제는 역순).
> - API 인증은 세션 로그인 여부뿐이다. 메뉴 권한은 `checkApiPermission()` 이 따로 본다(`BuilderApiPermissionTrait`, `permissionFlags` 의 플랫폼, 기본 `admin`). 그 밖의 플랫폼이나 메뉴 권한으로 가를 수 없는 민감한 엔드포인트는 hook에서 `session->userdata('user_cd')` 등을 직접 확인한다.
> - 존재하지 않는 hook 이름(예: `afterAddData`)은 호출되지 않는다. 이름과 시그니처를 이 표와 맞춘다.

---

## 5. 자주 쓰는 패턴

### 5-1. 목록 정렬 지정

`executeList()`에서 `orderBy`를 넣고 parent를 부른다. 클라이언트 요청으로는 orderBy를 바꿀 수 없으므로(GET 키는 모두 where가 됨) 서버에서 정한다.

```php
// bizsoft_dev api/Themes.php
protected function executeList($data, $model = null): array
{
    $data['orderBy'] = ['theme_id' => 'asc'];
    return parent::executeList($data, $model);
}
```

`beforeList()`에서 넣어도 같다(`Categories::beforeList`: parent 후 `$data['orderBy'] = ['category_srt' => 'ASC']`). 지정하지 않으면 `MY_Model::orderBy()`가 AI identifier DESC → `created_dt` DESC 순으로 기본 정렬한다.

### 5-2. 목록 조건 추가

`beforeList()`에서 parent **전에** 조건을 넣는다.

```php
// api/MenuList.php
protected function beforeList($data): array
{
    $data['where']['depth'] = 1;
    $data['orderBy'] = ['srt' => 'asc'];
    return parent::beforeList($data);
}

// api/SysCode.php
protected function beforeList($data): array
{
    $data['whereNot'] = ['sml_cd' => '000'];
    return parent::beforeList($data);
}
```

- 화면에서 고정 조건을 주려면 admin 컨트롤러의 `API_PARAMS`(GET 파라미터 → `where`)를 써도 된다.
- 로그인 사용자 기준 제한: bizsoft `Frames::beforeList`처럼 세션 값을 보고 `$data['whereIn'][...]`를 넣는다.
- join이 필요하면 `beforeGet()`에서 `$data['join']`을 넣거나(`MenuAuth::beforeGet`) 모델의 `getList/getData/getCnt`에서 붙인다.
- `defaultList`는 목록 조건이 아니라 저장 기본값이다.

### 5-3. 응답에 계산 필드 추가

```php
// bizsoft_dev api/Themes.php
protected function transformView($data): object
{
    $data->theme_preview = base_url('/module/iframe/preview/'.$data->theme_path.'?isTheme=1');
    return parent::transformView($data);
}
```

화면 모드별로 다르게 가공하려면 `$this->mode`(GET `_mode`: 목록 `list`, 폼 `form`, 상세 `view`, 옵션 `option`)로 분기한다. 목록에서만 무거운 조회를 하면 폼 로드가 가벼워진다.

```php
// bizsoft_dev api/Apis.php
protected function transformView($data): object
{
    $data = parent::transformView($data);

    switch ($this->mode) {
        case 'list' :
            $data->api_cd = $this->getCodeName(['cmb_cd' => $data->api_cd]);
            break;
        case 'form' :
            $data->api_fields = $this->Model_Api_Fields->getList(
                ['field_name','field_nick','field_feature','use_yn'],
                ['where' => ['api_id' => $data->api_id], 'orderBy' => ['field_id' => 'asc']]
            );
            break;
    }
    return $data;
}
```

- parent를 **먼저** 부르면 `created_id`는 이미 로그인 id 문자열로 바뀌어 있고 파일 컬럼은 배열이다. 원래 값(user_id 숫자, file_id)이 필요하면 parent 전에 읽는다.
- `transformView()`는 행마다 불리므로 안에서 쿼리를 하면 행 수만큼 실행된다. 목록이 크면 `transformList()`를 오버라이드해 한 번에 조회한다.
- 모든 엔티티 공통으로 바꿀 것은 `api/Common::transformViewByMode()`에 둔다.

### 5-4. 저장 전 검증·값 보정

형식 검증은 form config `rules`로 한다([form.md](form.md) 9장). 여러 필드에 걸친 업무 규칙은 `beforeAdd`/`beforeModify`에서 검사하고 `response()`로 끊는다.

```php
// bizsoft_dev api/Frames.php
protected function beforeAdd($dto, $model = null): array
{
    $this->validateCategoryDisplay($dto);   // 위반 시 $this->response(['code' => BAD_REQUEST, 'msg' => …]) → exit
    $this->validateLiveQtime($dto);

    parent::beforeAdd($dto, $model);
    $dto['frame_uuid'] = generate_uuid_v4(); // 서버 생성 값
    return $dto;
}

protected function beforeModify($key, $dto): array
{
    $this->validateCategoryDisplay($dto);
    $this->validateLiveQtime($dto, $key);
    return parent::beforeModify($key, $dto);
}
```

검증 전에 값을 보정하려면 `beforePost()`에서 parent 결과를 고친다(이 경우 고친 값은 검증되지 않는다).

```php
// api/Categories.php
protected function beforePost($key = 0, $model = null): array
{
    list($key, $data) = parent::beforePost($key);
    if($data['use_yn'] === 'N') $data['category_srt'] = 0;
    return [$key, $data];
}
```

등록·수정 공통 처리는 `beforePost`, 한쪽만이면 `beforeAdd`/`beforeModify`를 쓴다. `beforeAdd`에 들어올 때 `$this->idData`는 비어 있고(non-AI 모델은 `parent::beforeAdd()`가 PK 값으로 채움), `beforeModify`에서는 URL key/GET 식별자로 채워져 있다.

### 5-5. 저장 후 연관 데이터 처리

`afterAdd`/`afterModify`의 `$dto`에는 폼의 비컬럼 필드(반복 그룹 등)가 그대로 남아 있고, 등록이면 생성된 identifier도 들어 있다. 처리 후 **마지막 줄**에서 parent를 불러 응답한다. 반복 그룹에는 더하기만 하고 채우지 않은 행도 검사 없이 들어 있으므로([form.md](form.md) 7-5) 저장하기 전에 거른다.

```php
// bizsoft_dev api/Apis.php
protected function afterAdd($dto)
{
    if($dto['active_yn'] === 'Y') $this->processAPIActiveYN($dto['api_id'], $dto['api_cd']);
    $this->processAPIFields($dto['api_id'], $dto['api_fields']);   // 자식 테이블 delData + addList
    parent::afterAdd($dto);
}

protected function afterModify($key, $dto)
{
    if($dto['active_yn'] === 'Y') $this->processAPIActiveYN($dto['api_id'], $dto['api_cd']);
    $this->processAPIFields($key, $dto['api_fields']);
    parent::afterModify($key, $dto);
}
```

자식 테이블이 여러 개면 bizsoft `Frames`처럼 `processXData($dto)`를 나열하고, 삭제 시 `afterRemove($key)`에서 `frame_id`로 자식 행을 `delData()`한다. 삭제 전에 경로 등 값을 보관해야 하면 `beforeRemove`에서 프로퍼티에 저장해 두고 `afterRemove`에서 쓴다(bizsoft `Templates`).

### 5-6. 저장 흐름 교체

기본 파이프라인이 맞지 않으면 `executeX`를 바꾼다.

```php
// api/MenuAuth.php — 복합 PK 모델에서 PATCH 바디에 PK가 없으므로 idData로 갱신
protected function executeModify($key, $dto, $bool, $model = null): array
{
    $dto = $this->setData($dto, $model);
    $this->modData($dto, $this->idData, $bool, $model);
    return $dto;
}

// api/Categories.php — 저장 후 정렬 재계산
protected function executeAdd($dto, $bool, $model = null): array
{
    $dto = parent::executeAdd($dto, $bool, $model);
    $this->reorderList('category_srt', 'category_id', 'parent_id', ['where' => ['use_yn' => 'Y']], $dto);
    return $dto;
}
```

- 다른 모델에 한 행을 넣을 때는 `parent::executeAdd($dto, $bool, $this->Model_X)`처럼 `$model`을 넘긴다. 이때 반환값은 그 모델 컬럼만 남은 배열이다.
- 목록 파이프라인을 다른 엔드포인트에서 재사용하려면 `$this->list([], false)['list']`(응답 없이 반환, `MenuList::cachingMenu`)나 `$this->handleGet()`(`Logs::userAccess_get`)를 부른다.
- 아예 응답 형식이 다르면 `index_get()`을 오버라이드한다(bizsoft `FrameTraffics`). 이때 `reformat_get_data($this->input->get(), $this->exceptValidateKeys)`로 같은 조건 형식을 얻을 수 있다.

### 5-7. 부모-자식 모델 함께 저장

한 폼이 두 테이블에 걸치면 생성자에서 부모를 `Model_Parent`, 주 모델을 `Model`로 로드하고, 자식 모델에 `foreignKeyList`를 선언한다.

```php
// api/Administrators.php
$this->validateModel('Model_User', 'Model_Parent');
$this->validateModel('Model_Administrator', 'Model');
$this->setProperties($this->Model);
$this->defaultList = ['user_cd' => 'USR001', 'use_yn' => 'Y', 'del_yn' => 'N', 'approve_yn' => 'Y', 'withdraw_yn' => 'N'];

// models/Model_Administrator.php
public array $foreignKeyList = [
    'user_id' => ['table' => 'user', 'column' => 'user_id', 'model' => 'Model_User'],
];
```

동작:

1. 검증(`beforePost`): 각 모델의 `notNullList`를 검사한다. `Model`의 `user_id`는 앞 모델(`Model_Parent`, AI)이 생성할 FK로 판단되어 필수 검사에서 빠진다(`fk.model == get_class(앞 모델)` 또는 `fk.table == 앞 모델 table`, 그리고 `fk.column == 앞 모델 identifier`). 부모의 필수 컬럼은 `defaultList`로 채운다.
2. 등록(`executeAdd`): `Model_Parent` INSERT → `dto['user_id']` 채워짐 → `Model`의 `applyForeignKeyValues()`가 빈 `user_id`를 `dto[fk.column]`로 채움 → `Model` INSERT. 응답 `data`는 두 identifier가 모두 든 `idData`.
3. 수정(`executeModify`): 메인 `Model`은 URL 식별자(`$this->idData`), 부모·자식 모델은 **메인 행이 가리키는 값**으로 where를 만든다(`Model->getDataWhere(idData)`, 모델 join 포함). 바디의 `user_id` 등은 무시하므로 바디로 다른 회원을 고칠 수 없다. 앞 모델을 가리키는 FK 컬럼은 SET 에서 빠진다.
   - `Model_Child` 는 두 가지로 만든다(`tests/app/unit/ModelChildModifyTest.php`): ① 1:1 확장 표 — 자식 PK 가 메인 키(예: `company_id`, non-AI). 메인 행에 그 값이 있으므로 그대로 된다. ② 자식이 자기 AI 키(`detail_id`)를 가지면 메인 모델 `getData` 가 자식 표를 join 해 `detail_id` 를 돌려줘야 한다. join 이 없으면 수정은 400(식별자 없음)으로 멈춘다.
4. 삭제(`executeRemove`): `Model->getDataWhere(idData)`로 기준 행을 읽고(join으로 `user_id` 포함) `Model_Child → Model → Model_Parent` 순서로 `delData()`. `Model_Child` 는 메인에 딸린 자식 행을 **소유 FK** 로 모두 지운다(2026-12-03 사용자 결정, `makeChildDeleteIdData`). 소유 FK 는 메인 PK 를 가리키는 FK 중 `'owner' => true` 로 표시한 것, 표시가 없으면 자식이 자기 AI 키를 가질 때, FK 이름이 메인 키 이름과 같은 것(`company_id` → `company.company_id`)이다. 이름이 다른 FK(`recommender_id` → `user.user_id`)는 `owner` 를 붙여야 소유로 본다. 어느 경우든 소유 FK 가 메인 PK 컬럼을 모두 덮어야 한다(복합 PK 면 컬럼마다 하나씩). 소유 FK 를 정하지 못하거나 값이 비면, 그리고 다른 모델은 각자의 identifier 값으로 지운다. 기준 행에 부모 identifier 컬럼이 같은 이름으로 있어야 부모까지 삭제된다.

조회는 모델 쪽 join이 담당한다(`Model_Administrator::getList/getData/getCnt`가 `user`를 join).

### 5-8. 에러 응답 보내기

hook 어디서든 `$this->response([...])`를 부르면 출력 후 **exit**한다. 별도 return이 필요 없다.

```php
// api/SysCode.php
if ($this->Model->getCntWhere(['big_cd' => $this->bigCd]) > 1) {
    $this->response(['code' => BAD_REQUEST, 'msg' => 'You Should Delete Codes In The Category']);
}
```

HTTP 상태와 응답 형태(`MY_Controller_API::response()` → `MY_Controller::setResponseData()`):

- `$http_code`를 생략하면 `floor(code / 10)`이 HTTP 상태다(`code`도 없으면 500). 코드는 `config/extra/custom_status_constants.php`에 있다: `DATA_RETRIEVED 2001→200`, `DATA_CREATED 2010→201`, `DATA_EDITED 2005`, `DATA_DELETED 2006`, `BAD_REQUEST 4000→400`, `EMPTY_REQUIRED_DATA 4002→400`, `NO_PERMISSION 4031→403`, `DATA_NOT_EXIST 4041→404`, `DATA_ALREADY_EXIST 4090→409`, `INTERNAL_SERVER_ERROR 5000→500`.
- 본문: `{status, code, msg, data: [], errors: []}`. `msg`를 생략하면 `status_code_lang.php`의 문구. `data`가 리스트가 아니면 배열로 감싼다. 4xx/5xx에서 `errors`를 안 주면 기본 오류 1건이 들어간다. `extra`의 키는 최상위로 펼쳐진다.
- 필드 단위 오류는 `responseError($error, $response, $http_code)`를 쓴다. `$error`는 `['location','param','value','type','msg']` 한 건 또는 그 리스트. `$response['code']`가 있으면 HTTP 상태는 코드에서 계산되고, 없으면 `$http_code`(기본 500)를 쓴다.
  - 한 건으로 보낸 `msg` 는 화면의 알림 글이 된다(`$response` 에 `code`·`msg` 를 주면 그것이 먼저다). `param` 이 배열이면 개발자용으로 보고 `errors` 에만 남는다.

```php
$this->responseError(
    ['location' => __METHOD__, 'param' => 'end_date', 'type' => 'range', 'msg' => '종료일이 시작일보다 빠릅니다.'],
    ['code' => BAD_REQUEST, 'msg' => '기간을 확인하세요.']
);
```

> **주의**
> - `code` 없이 `response(['msg' => …])`만 보내면 HTTP 500, `status:false`, `code:5000`이 된다. 항상 `code`를 넣는다.
> - `afterX`에서 오류(4xx·5xx)로 끊으면 그 요청의 저장이 롤백된다. 파일·외부 호출과 트랜잭션을 쓰지 않는 엔드포인트(`$noTransactionEndpoints`, `$useRequestTransaction = false`)는 남으므로 거부할 검사는 `beforeX`에서 한다.
> - `executeRemove()` 앞에서 삭제 거부 여부를 정하려면 `beforeRemove()`에서 응답한다. `$data`가 비어 있으므로 필요한 값은 `$this->idData`로 다시 조회한다.
> - 디버그용 `show_error()`는 JSON이 아닌 HTML 500을 낸다. API hook에서는 `response()`/`responseError()`를 쓴다.

---

## 6. 공통 모델 메서드

### 6-1. 메서드

`Model_Common`(조회·저장)과 `MY_Model`(쿼리 빌더 조각). `$dto`는 6-2의 조건 배열이다.

| 메서드 | 인자 | 반환 | 비고 |
|---|---|---|---|
| `getList($select = [], $dto = [], $filter = [])` | select 컬럼 목록, 조건, 별도 필터 | stdClass 배열. **select가 1개면 값 배열** | select가 비면 모델 전체 컬럼(+del/use/created/updated) |
| `getListWhere($select, $where)` | | 위와 같음 | `getList($select, ['where' => $where])` |
| `getData($select = [], $dto = [])` | | stdClass 또는 null. **select가 1개면 스칼라** | `limit/orderBy/groupBy` 키는 무시. 조건 키 없이 `['col' => v]`를 주면 조건이 적용되지 않는다 |
| `getDataWhere($select, $where)` | | 위와 같음 | `getData($select, ['where' => $where])` |
| `getCnt($dto = [], $filter = [])` | | int | `limit/orderBy/groupBy` 무시 |
| `getCntWhere($where)` | | int | |
| `addData($set, $bool = false)` | 컬럼 배열, 반환 형식 | `$bool=false`: insert id(non-AI는 0), `true`: 트랜잭션 성공 bool | 모델 컬럼 외 키는 버림. `created_dt/created_id` 자동. non-AI면 `$bool`은 강제로 false |
| `addList($set)` | 행 배열 | bool | `insert_batch`. created 컬럼 자동 |
| `modData($set, $where, $bool = false)` | | `false`: affected rows, `true`: bool | `updated_dt/updated_id` 자동. where 값에 배열 금지(`show_error`). **where가 비면 전체 행 갱신** |
| `modNumb($field, $count, $where)` | | 위와 같음 | `field = field + count` |
| `delData($where, $bool = false, $isSoftDelete = true, $set = [])` | | | `isDelYn`이면 `del_yn='Y'` UPDATE(+`$set`), 아니면 DELETE |
| `checkDuplicate($where, $whereNot = [], $isIncludeDeleted = true)` | | 행 수 | `uniqueKeyList`가 비면 false |
| `reorder($where, $sortField, $sortItem, $newIndex)` | | | 정렬 번호 재부여 |
| `truncate()` | | | |
| `getColumnList()` | | 컬럼명 배열 | notNull+null(+del_yn/use_yn) |
| `getDataQuery($sql, $binds)` / `getListQuery` / `getCntQuery` | 바인딩 SQL | row / result / cnt | 복잡한 쿼리는 이것과 바인딩을 쓴다 |

### 6-2. 조건 배열(`$dto`) 형식

`Model_Common::setCondition()`이 아래 키만 처리한다. 다른 키는 무시되므로 `$data`에 임시 값(`extraFields`, `list` 등)을 함께 넣어도 된다.

| 키 | 형식 | 처리 |
|---|---|---|
| `where` | `['col' => v]` 또는 그 리스트 | 값이 배열이면 `where_in`. 컬럼명에 연산자 가능(`'created_dt >=' => '2024-01-01'`). `'other.col'`처럼 테이블 지정 가능 |
| `whereIn` | `['col' => [v1, v2]]` | `where_in` (스칼라는 `[v]`로) |
| `whereNot` | `['col' => v 또는 [..]]` | `where_not_in` |
| `like` | `['col' => v]`, 값이 배열이면 OR 그룹 | `%v%` |
| `orLike` | - | `['fields' => [col, …], 'value' => v]` → `(col1 LIKE '%v%' OR col2 …)`. `fields` 생략 시 `strList` |
| `limit` | `['limit' => n, 'offset' => m]` 또는 `[n, m]` | 목록만 |
| `orderBy` | `['col' => 'asc']` 또는 그 리스트 | 목록만. 없으면 기본 정렬 |
| `groupBy` | `'col'` 또는 `['a','b']` | 목록만 |
| `join` | `['table'=>, 'matches'=>[joinCol => baseCol], 'select'=>'*'\|'a,b'\|[..], 'direction'=>'left']` 또는 그 리스트 | 같은 테이블 join은 한 번만 |
| `filter` | 아래 filter 형식 | `setFilter()` |

`filter` 형식(`reformat_get_data()`가 GET `filters`로 만든다, [list-filter.md](list-filter.md) 5-6):

```php
'filter' => [
    'where'    => ['col' => v],
    'whereIn'  => ['col' => [v1, v2]],
    'whereNot' => ['col' => [..]],
    'like'     => [['field' => 'col', 'value' => 'kw'], ['field' => '', 'value' => 'kw']],  // field 비면 strList 전체 OR
    'date'     => ['on_date' => 'Y-m-d'] 또는 ['start_date' => …, 'end_date' => …],          // filteringDateColumn 기준
]
```

모든 조회에 `isDelYn`이면 `del_yn='N'`, `isUseYn`이면(where에 `use_yn` 키가 없을 때) `use_yn='Y'`가 자동으로 붙는다. 비활성 행까지 보려면 where에 `use_yn`을 명시하거나 모델의 `useUseYnAsBase`를 끈다.

GET 요청이 조건으로 바뀌는 규칙(`reformat_get_data()` → `sanitizeRequestConditions()`): `exceptValidateKeys`(`_mode, _submode, _event, _, select, format, draw, pageNo, limit, searchWord, searchCategory, filters`)를 뺀 파라미터 중 **빈 값(null·''·[])이 아닌 것**은 `where[key] = value`(`'0'`도 조건으로 씀), `filters`는 `filter`, `render`는 그대로 전달된다. `select`는 `reformat_request_select()`가 단순 컬럼명만 남긴다. 그다음 `sanitizeRequestConditions()`가 허용 목록에 없는 `where`·`filters[where|whereIn|whereNot|like]` 키를 버리고, `filters[date]`는 `start_date`·`end_date`·`on_date`만 남긴다. 허용 목록은 `getAllowedRequestFields()`: 메인 `Model` 컬럼(`col`, `{table}.col`) + `Model_Parent`·`Model_Child` 컬럼(`{table}.col`만, 조건이 메인 테이블에 붙기 때문) + form/list/view 설정 필드(테이블 접두어가 있거나 메인 컬럼일 때) + filter 설정 필드(`filter_{class}_{method}_config` 등) + 컨트롤러의 `$allowedRequestFields`. `$deniedRequestFields`(`password`, `user_api_key`, `api_key`, `token`, `secret`, `salt`)와 form `type => 'password'` 필드는 접두어가 붙어도 항상 뺀다. hook에서 직접 넣는 조건은 거르지 않는다.

`filters[like]` 의 `field` 를 비운 전체 검색은 메인 `Model`의 `strList` 중 위 허용 목록에 든 칸만 검색한다(요청의 `fields` 는 버림, v3.0 감사). `{엔티티}/options` 는 쿼리에 식별자가 있어도 단건 view 로 가지 않고 목록으로 답한다.

쓰기 요청 본문(POST·PUT·PATCH)은 `filterWritableRequestFields()` 가 먼저 거른다: 모델 칸(파이프라인 모델의 `notNullList`·`nullList`·`del_yn`·`use_yn`) 중 form 설정에 없는 칸과, `subtype => 'readonly'` 이면서 `$deniedRequestFields` 인 칸(`user_api_key` 등)을 뺀다(주소 검색처럼 화면이 채우는 readonly 칸은 저장). 수정이면 모델 식별자는 남긴다. 모델 칸이 아닌 키와 `defaultList`·hook 이 넣는 값은 영향이 없고, form 설정이 없는 엔티티는 거르지 않는다. 화면 밖에서 받아야 하는 칸은 컨트롤러의 `$writableRequestFields` 에 적는다. PATCH 는 보내지 않은 onoff 칸을 `'N'` 으로 채우지 않는다.

> **주의**
> - `getData()`/`getList()`의 두 번째 인자에 `['col' => v]`를 바로 넣으면 조건이 무시되고 첫 행이 나온다. 반드시 `['where' => …]` 또는 `*Where()` 메서드를 쓴다.
> - `checkDuplicate()`는 `where()` 기본 조건을 끄고 센다. 미사용(`use_yn='N'`) 행도 포함하고, 삭제 행(`del_yn='Y'`)은 `isIncludeDeleted`(form `check_delete`)일 때만 포함한다.
> - GET의 `'0'` 값은 truthy가 아니어서 where 조건이 되지 않는다.

---

## 7. 상태 변수

hook 안에서 읽을 수 있는 프로퍼티. "설정 시점"이 생성자보다 늦은 값은 생성자에서 읽으면 비어 있다.

| 프로퍼티 | 설정 위치 / 시점 | 의미 |
|---|---|---|
| `$this->Model`, `Model_Parent`, `Model_Child` | 엔티티 생성자 | 주 모델·부모·자식. 이름이 고정이다 |
| `$this->mode` | `_remap()` (생성자 이후) | GET `_mode`: `list`, `view`, `form`, `option`, `''`. POST 바디의 `_mode`는 반영 안 됨 |
| `$this->submode` | `_remap()` | GET `_submode`. 코어에서 읽는 곳은 없다 |
| `$this->flag` | `MY_Builder_API::__construct()` | URL 첫 세그먼트. `api`면 `'web'`, `/admin/api/...`면 `'admin'` |
| `$this->routeTitle` | 엔티티 생성자 또는 메서드 | 사용자 로그 문구의 대상 이름 |
| `$this->idData` | `checkIdentifierExist()`(before*), `beforeAdd()`(non-AI), `addData()`(AI insert id) | 현재 대상 행의 식별 조건. 등록·수정 응답의 `data` |
| `$this->identifier`, `primaryKeyList`, `uniqueKeyList`, `fileList` | `setProperties()` | 주 모델에서 복사. `fileList`를 바꾸면 `transformView()`와 업로드 실행 여부에만 영향(실제 업로드 대상은 `model->fileList`) |
| `$this->defaultList` | 엔티티 생성자 | POST/PUT 기본값 |
| `$this->listConfig`, `formConfig`, `viewConfig` | `setProperties()`, GET/POST/PUT/PATCH | `builder_*_base`와 병합된 config. DELETE에서는 `[]` |
| `$this->listConfigName`, `formConfigName`, `viewConfigName` | 부모 생성자가 `''`일 때만 `list_{builder_config_name(class)}_config` 등으로 채움 | 다른 config를 쓰려면 프로퍼티 기본값으로 선언하거나 `setProperties()` 전에 대입 |
| `$this->setConfig` | 프로퍼티 기본값 `true` | `false`면 `setProperties()`가 config를 읽지 않음(`Auth`는 인자로 `false`) |
| `$this->exceptValidateKeys` | 부모 생성자에서 대입 | GET에서 where로 바꾸지 않을 키. 추가하려면 parent 생성자 **이후**에 `[] =` |
| `$this->validateMessages`, `validateCallback` | 부모 생성자에서 `[]`로 초기화 | 필수값 메시지 / 필수 검사를 대신할 메서드명(`[col => 'methodName']`, 인자 없이 호출). parent 이후에 설정 |
| `$this->transTargetKeys` | 부모 생성자에서 `[]` | `['list' => [col…], 'view' => [col…]]`: 해당 모드에서 옵션 값을 텍스트로 치환. parent 이후에 설정 |
| `$this->noIndexMethod` | 부모 생성자와 `_remap()` | `true`면 `index_*` 로 떨어지는 요청(식별자 주소 포함)과 빌더 공통 엔드포인트(`duplicate`·`options`·`prepareExports` 등 물려받은 것)를 404. 그 컨트롤러가 직접 선언한 엔드포인트만 열린다 |
| `$this->checkOwner` | 수정·삭제·파일 삭제 (`checkOwnerTarget`) | `true`면 시스템 관리자가 아닌 사용자는 `created_id` 가 자기인 행만 바꾼다(아니면 403 `owner`). 화면 `properties.checkOwner` 는 버튼만 숨긴다 |
| `$this->disabledEndpoints` | `_remap()` (권한 검사 전) | 끌 엔드포인트 `'{메서드}_{http}'` 목록 → 404. 공통 엔드포인트를 리소스별로 끌 때(예: `['index_delete', 'duplicate_post', 'validateExcel_post', 'uploadExcel_post', 'deleteExcelFile_patch']`). 식별자 주소는 `index_{http}` 로 본다. 화면 버튼은 route·list 설정에서 따로 끈다 |
| `$this->apiRoute`, `apiBaseUri`, `apiUri` | `api/Common` 생성자, `_remap()` | `apiUri` = `base_url({flag}/api/{class})` |
| `$this->methods['{name}_{http}']` | 엔티티 생성자 | RestController 메서드별 `key`(API key 필요 여부), `log`(요청 로그) |
| `$this->devMode` | `MY_Controller` | `ENVIRONMENT !== 'production'` |
| `$this->session->userdata(...)` | 세션 | `user_id`, `user_cd`, `name`, `is_admin`, `is_sys_admin` 등 |

> **주의**
> - 생성자에서 `$this->mode`로 분기하면 항상 `''`이다. 모드 분기는 hook 안에서 한다.
> - `noIndexMethod`는 `_remap()`에서도 보므로 생성자에서 parent 이후에 켜도 된다(`Setup`). 프로퍼티 기본값 선언(`Logs`, `Auth`)도 같다.
> - `validateMessages`, `validateCallback`, `transTargetKeys`, `exceptValidateKeys`를 프로퍼티 기본값으로 선언하면 부모 생성자가 덮어쓴다.
> - `MY_Builder_API`의 `table`, `notNullList`, `nullList`, `strList`, `intList` 프로퍼티는 선언만 있고 채워지지 않는다. 모델 값은 `$this->Model->…`로 읽는다.

## 8. 엔드포인트 기능 설정 (api_method_config)

RestController가 요청마다 제어하는 기능(인증 방식, API 키, 로그, 요청 제한)은 `config/extra/api/api_method_config.php` 한 곳에서 엔드포인트별로 정한다. 컨트롤러 생성자에 `$this->methods`를 쓰거나 `rest_config.php`에 `auth_override_class_method_http`를 추가하지 않는다.

```php
$config['api_method_config'] = [
    'auth' => [                                   // API 클래스: URL 세그먼트 그대로
        'login'  => ['post' => ['auth' => 'none', 'key' => false, 'log' => false]],
        'logout' => ['post' => ['key' => false, 'log' => false]],   // auth 생략 → rest_auth(session)
    ],
    'sysCfg' => [
        '*' => ['*' => ['log' => false]],         // 클래스 전체·모든 HTTP 메서드
    ],
];
```

키 구조: API 클래스 → 메서드(URL 세그먼트 그대로, 기본 메서드는 `index`, 전체는 `*`) → HTTP 메서드(`get`·`post`·`put`·`patch`·`delete`, 전체는 `*`). 한 요청에 여러 항목이 맞으면 `[*][*]` → `[*][http]` → `[메서드][*]` → `[메서드][http]` 순으로 덮어쓴다.

| 키 | 값 | 효과 | 적용 위치 |
|---|---|---|---|
| `auth` | `none`·`session`·`basic`·`digest`·`whitelist` | 인증 방식 덮어쓰기. 생략하면 `rest_auth` | 부모 생성자 전에 `auth_override_class_method_http`로 넣음 → `RestController::_auth_override_check()` |
| `key` | bool | API 키 검사 여부(`rest_enable_keys`가 켜져 있을 때) | `$this->methods['{메서드}_{http}']` → `RestController::_remap()` |
| `log` | bool | `rest_logs` 기록 여부 | 〃 |
| `limit` / `time` | int / 초(기본 3600) | `time` 초 동안 허용할 요청 수(`rest_enable_limits`) | 〃 → `_check_limit()` |
| `limit_always` | bool | 로그인한 회원도 `limit` 을 지키고 회원 번호로 센다. 없으면 토큰을 보낸 회원은 건너뛴다 | 〃 |
| `level` | int | 필요한 API 키 레벨 | 〃 |
| `resource` | 엔티티 설정 이름 | 이 API가 쓸 form·list·view 설정 이름(생략하면 API 클래스명). 화면이 route `resourceConfig`로 다른 설정을 쓰면 같은 값을 준다(예: `users` → `myinfo`) | `MY_Builder_API::__construct()` |
| `permission` | `menu`·`mode`·`super`·`check`·`public`·`web` | 메뉴 권한 검사(`/admin/api/*`). `menu`: 연결할 메뉴 `class` 또는 `class/method`(생략하면 API 클래스명), `mode`: 검사할 권한 자리, `super`: 시스템 관리자만, `check: false`: 검사 생략, `public: true`: `/api/*`에도 열고 검사 생략, `web`: `false` 면 `/api/*`에서 닫음, `'member'` 면 로그인한 회원에게만 엶(8-3) | `MY_Builder_API::checkApiPermission()` |

- 파일 위치: `custom_routes.php`의 `api_folders`에 있는 폴더마다 `config/extra/{폴더}/{폴더}_method_config.php`(`$config['{폴더}_method_config']`)를 둔다. 기본 `api` 폴더는 `config/extra/api/api_method_config.php`. API 폴더의 컨트롤러는 모두 `MY_Controller_API`를 상속하므로(빌더 기능이 필요하면 `MY_Builder_API`) 빌더를 쓰지 않는 API에도 적용된다.
- 읽는 곳: `MY_Controller_API::applyApiMethodAuth()`(부모 생성자 전), `applyApiMethodFeatures()`(부모 생성자 후). 현재 요청에 적용된 값은 `$this->apiMethodFeature`에 있다.
- 없는 메서드로 들어온 요청(`/api/companies/6` 같은 식별자 경로)은 RestController가 `index_{http}`로 처리하므로 설정도 `index` 기준으로 찾는다.

> **주의**
> - 우선순위: 컨트롤러가 `$this->methods`를 직접 지정하면 그 값 > `api_method_config` > `rest_config`.
> - `auth`는 HTTP 메서드를 `$this->input->method()`(실제 요청 메서드)로 판단한다. 메서드 덮어쓰기(`_method`·`X-HTTP-Method-Override`)는 끈다(`enable_emulate_request=false`, v3.0 감사).
> - 메서드 이름 대소문자가 선언과 다르거나(`/PREPAREEXPORTS`), 메서드·클래스 세그먼트에 형식 접미사(`.json` 등)가 붙거나, 클래스 이름이 `lcfirst` 기준으로 선언과 다르면 404. 허용 목록 밖 HTTP 메서드는 405 (`MY_Controller_API::applyApiMethodAuth`).

### 8-1. 메뉴 권한 검사 (`checkApiPermission()`)

`MY_Builder_API::_remap()`이 요청마다 부른다. 적용 플랫폼은 `$permissionFlags`(기본 `['admin']`, 즉 `/admin/api/*`).

그 밖의 플랫폼(`/api/*` 등)은 `permission.public => true`나 `permission.web => 'member'`(8-3)로 연 API만 받고 나머지는 404다 (`MY_Builder_API::__construct()`). 템플릿에서 열린 API는 `auth`·`setup`뿐이다. 같은 컨트롤러가 두 경로로 열리므로, 공개하면 메뉴 권한 없이 호출된다는 점을 확인하고 연다.

- 시스템 관리자가 아니면 자기보다 높은 회원 등급(코드 숫자가 작을수록 높음)을 저장할 수 없고(`checkUserGradeValue()`: 등록·수정·복제·엑셀 값), 그런 등급의 회원 행을 수정·삭제할 수 없다(`checkUserGradeTarget()`). 위반은 403 `reason=grade`. 등급 순서가 다른 프로젝트는 오버라이드한다.
- 부모·자식 표의 수정 대상은 메인 행이 가리키는 행으로 정한다 (`executeModify()`). 본문의 `user_id` 같은 부모 키는 대상 지정에도 저장에도 쓰지 않는다.
- 본문의 식별자·부모 키가 비어 있지 않은데 수정 대상과 다르면 검증 전에 403 `reason=body_key` (`checkBodyKeys()`). 등록은 부모 키를 받지 않는다. `is_unique`가 이 값으로 자기 행을 제외하므로, 그대로 두면 다른 회원의 `id`로 바꿀 수 있기 때문이다.
- 업로드 설정에 `'private' => true`를 넣은 필드는 `application/uploads/{화면}/{연도}/`에 저장하고, `file_link`는 `{플랫폼}/{화면}/downloader/{file_id}`로 응답한다. 받으려면 로그인, 올린 화면과 같은 주소, 그 화면 읽기 권한이 필요하고, 행 단위 소유 확인은 화면 컨트롤러에서 `canDownloadFile($file)`을 재정의한다. S3를 쓰면 CDN에서 `application/uploads` 경로를 막아야 하고, nginx는 `application/` 차단을 서버 설정에 넣어야 한다. 이미 올린 파일은 옮기지 않는다.
- 환경값 유형은 `text`, `password`, `dropdown`(`custom_options` `cfg_type`)이다. `dropdown`은 `cfg_options`에 선택지를 한 줄에 하나씩 `값|표시명`으로 저장한다 (`|표시명`은 값을 비우는 선택지). 값은 선택 상자로 고르고 탭에는 표시명이 나오며, 서버는 선택지에 있는 값만 받는다.
- `password` 유형의 값은 환경값 화면·API 응답·내보내기에 나오지 않는다. 있는지만 `cfg_val_set`(`Y`·`N`)과 "설정됨"으로 알리고, 비워 보내면 저장된 값이 남는다. 다른 유형으로 바꾸려면 값을 다시 입력해야 하고(400), 값을 없애려면 환경값을 지운다. 코드에서는 모델로 읽는다. DB 에는 평문으로 저장된다. 환경값은 유형과 관계없이 `cfg_val` 로 검색하지 못한다.
- 저장 때 공백을 합치지 않을 칸은 모델의 `multilineList`에 넣는다 (예: `Model_Sys_Cfg::cfg_options`).
- 가입 필드와 비밀번호 찾기 방식은 시스템 > 환경값 설정의 SYS_USER 카테고리(`tbl_sys_cfg` `big_cfg=SYS_USER`)에서 정한다. 아래는 관리자 쪽(`/admin/auth/*`, `/admin/api/auth/*`)의 찾기다. 사용자 페이지의 찾기는 규칙이 다르다(8-6). 이메일을 쓰지 않으면 비밀번호 찾기, 전화번호를 쓰지 않으면 아이디 찾기가 404다. 재설정은 `MAIL_HOST`와 `APP_URL`이 있을 때만 메일 링크(`APP_URL` 기준)로 한다. 메일 설정이 없으면 재설정 토큰을 주지 않고 비밀번호 표시(아래)로 대신한다. 이때 회원 모델 `uniqueKeyList`에 `id` 말고 고유 칸(이메일 등)이 없으면 비밀번호 찾기를 닫는다(404, 로그인 화면 링크도 숨김 — `password_find_without_mail_allowed`, 2026-11-29 결정). 값을 정하지 않으면 복호화 가능한 행은 일부를 가린 비밀번호, 아니면 "관리자에게 문의"다.
- 이름에 `password`가 들어간 필드와 `token`·`secret`·`api_key`·`authorization`, 환경값의 `cfg_val`은 요청 로그(`tbl_rest_logs`)와 오류 응답에서 가린다 (`is_sensitive_field()`). 다른 민감 필드가 있으면 이 함수에 추가한다. 실패한 쿼리도 값을 `?`로 바꿔 로그에 남긴다.
- `/api/auth/*`는 `.env WEB_AUTH_API`를 켠 프로젝트만 받고, 끄면 404다 (`permission.web`). `/admin/api/auth/*`와 가입은 이 값과 관계없다.
- 회원가입은 `.env SIGNUP_USER_CD`가 있을 때만 `/api/auth/signup`으로 받고, 등급은 요청 값 대신 이 값으로 저장한다. 받는 값은 `form_signup_config`의 아이디·비밀번호·이름·이메일·전화번호이고, 사용자 페이지의 가입 화면은 8-4. 회원 등급은 `USR010`(회원)을 쓴다. 비어 있으면 404, `/admin/api/auth/signup`은 항상 404. 관리자 등급(`USR000`~`USR002`)을 넣으면 가입을 닫는다(404).
- 가입 승인은 환경값 `SYS_USER_APPROVE_YN`(기본 `N`)으로 켠다. 켜면 가입한 회원은 `tbl_user.approve_yn`이 `N`으로 저장되고(요청 값은 쓰지 않음), 승인 전에는 로그인할 수 없다.
  - 막는 곳: 비밀번호 로그인(비밀번호가 맞은 뒤에만 `USER_NOT_APPROVED` 4033, HTTP 403), 자동 로그인 쿠키(키 행과 쿠키를 지움), 열린 세션·토큰(API 401, 화면은 안내 뒤 로그인 화면으로). 모두 `is_approval_pending()` 하나로 본다. 로그인 경로를 새로 만들면 이 함수를 부른다.
  - 승인: 관리자 화면 머리글의 가입 승인 아이콘(대기 수 표시) → `/admin/userApprovals`, API 는 `PATCH /admin/api/userApprovals/approve/{user_id}`. 메뉴 권한이 아니라 등급(`can_approve_signup()`: `USR000`·`USR001`)으로 열어 메뉴를 넣지 않아도 된다.
  - 승인을 쓰지 않을 때 가입한 회원, 이미 있던 회원, 관리자가 만든 계정은 `Y`라 나중에 켜도 막히지 않는다. 끄면 대기 중이던 회원도 로그인할 수 있고, 다시 켜면 다시 막힌다.
  - 메일은 보내지 않는다. 가입은 로그인 없이 부르는 API 라 가입마다 메일을 보내면 관리자에게 메일을 쏟아붓는 통로가 되고, 메일 서버 응답을 기다리는 동안 가입도 늦어진다.
- 새 비밀번호의 앞뒤 공백은 다듬지 않고 422 로 거부한다. 재설정·가입은 `strong_password` 규칙이(가운데 공백도), 관리자 화면의 등록·수정은 `setData()` 가 본다. 설치(`Setup::addSystemUser_post`)는 400 이다. 새 비밀번호 칸의 규칙에 `strong_password` 를 쓰면 `trim` 은 적지 않는다 — 다듬은 값으로 검사하고 보낸 그대로 저장하게 된다.
- 메뉴와 API 설정은 URL 대소문자와 관계없이 찾는다 (`/admin/api/SysCfg`도 같은 검사).

| 순서 | 조건 | 결과 |
|---|---|---|
| 1 | 시스템 관리자, 로그인 전 요청(auth `none` 엔드포인트), `permission.check === false`, `permission.public` | 통과 |
| 1-1 | 관리자 화면에 들어갈 수 없는 등급(`admin_base_config` 의 `allowedUserCds` 밖). 메뉴 권한 행이 있어도 같다 | 403 `reason=grade` |
| 2 | `permission.super`, 또는 연결된 메뉴가 `isSuper` | 시스템 관리자가 아니면 403 |
| 3 | 연결된 메뉴 없음 | 관리자 등급(`is_admin`)만, 아니면 403 |
| 4 | `CACHING_MENU=false`, 또는 메뉴 `isAuth=false` | 통과(화면과 같음) |
| 5 | 메뉴 권한 행 없음·숨김 | 403 |
| 6 | 요청 권한 자리가 꺼짐(여럿이면 모두 꺼짐) | 403 |

- 메뉴 연결: `permission.menu` → API 클래스와 같은 `class`의 nav 메뉴(여럿이면 API 메서드와 같은 `method`, 다음은 method 없는 메뉴).
- 권한 자리(`getApiPermissionMode()`): 목록 GET은 자리 검사 없이 메뉴 표시만(화면 목록과 같음), 단건 GET은 `read` 또는 `update`(수정 화면도 단건 조회를 씀), 식별자 없는 POST `create`, 식별자 있는 POST·PUT·PATCH `update`, DELETE `delete`. 이름 있는 엔드포인트는 `$permissionEndpointModes`(내보내기 `export`, 엑셀 `import`, `duplicate` `create`), 그 밖에는 GET 메뉴 표시만·DELETE `delete`·나머지 `update`. `permission.mode`가 있으면 그 값(`'read|update'`처럼 여럿이면 하나만 켜져도 통과, `''`이면 메뉴 표시만).
- 댓글 API(`comments`)는 글 메뉴(`articles`)의 `read` 자리 하나로 조회·등록·수정·삭제를 모두 본다(남의 댓글은 `Comments::canManageOthers` 가 따로 정하고 — 관리자(`USR001`)는 회원 댓글을 고치고 지우며, 파트너 등은 글 메뉴의 `delete` 가 있어야 지운다 —, 내보내기는 `export`). 글 메뉴의 class 가 다르거나 다른 엔티티의 댓글로 쓰면 `permission.menu` 를 그 메뉴로 바꾼다. `CACHING_MENU=false` 면 관리자 등급만.
- 권한 행(`getApiMenuAuth()`): 기본은 `menu_auth`에서 `grade_cd = 세션 user_cd`. 파트너별 권한처럼 다른 기준이면 프로젝트의 `api/Common`에서 오버라이드한다.
- 403 응답: `code = FORBIDDEN_ACCESS`, `errors[0].param.reason` = `super` | `menu` | 권한 자리.

### 8-2. 데이터 범위 (`getDataScope()`)

메뉴 권한이 "이 기능을 쓸 수 있나"라면, 데이터 범위는 "어느 행을 다룰 수 있나"다 (예: 파트너는 담당 회사 데이터만).

- 엔티티 API: `protected array $scopeFields = ['company_id'];` — 이 엔티티를 거르는 필드
- 프로젝트 `api/Common`: `getDataScope()`를 구현해 `[필드 => 허용 값 목록]`을 반환. 빈 배열이면 제한 없음(기본, 시스템 관리자 등)
- 코어가 자동 적용:

| 경로 | 동작 |
|---|---|
| 목록 GET, 내보내기 | `whereIn` 조건 추가 (`beforeList`가 같은 필드 조건을 넣었으면 교집합). 목록은 `beforeList` 앞뒤로 붙여, 그 안에서 세는 건수(datatable `recordsTotal`·`recordsFiltered`)도 범위 안만 센다 |
| 식별자로 지정한 행 (단건 GET, 수정 POST·PUT·PATCH, DELETE, `$scopeKeyEndpoints`) | 범위 밖이면 404 (`_remap`의 `checkDataScopeTarget()`) |
| 등록·수정 값 (`add()`·`modify()`) | 범위 필드 값이 범위 밖이면 404, 등록에서 범위 필드가 빠져도 404 |
| 엑셀 가져오기 | 행마다 등록과 같은 값 검사 |

- 범위 필드가 메인 Model 컬럼이 아니고 `Model_Parent`(join 한 부모 표) 컬럼이면 조회 조건은 `{부모 표}.col`로 붙는다(예: 관리자 목록을 `user_cd`로 나누기 → `user.user_cd`). 필드 이름은 `col` 그대로 주고, 저장 값 검사도 `col`로 한다.
- 첫 인자가 식별자인 프로젝트 엔드포인트(예: `getDefaultStyle/{id}`)는 엔티티에서 `$scopeKeyEndpoints`에 추가한다.
- 회사 컬럼이 없고 다른 키로 이어지는 엔티티(예: 로그 → `frame_id`)는 엔티티에서 `getDataScope()`를 오버라이드해 그 키의 허용 값을 반환한다.

### 8-3. 회원 API (`permission.web: 'member'`)

사용자 페이지의 회원이 쓰는 API 를 `/api/*` 에서 로그인한 회원에게만 연다(빌더-197). 비로그인은 401, 적지 않은 엔드포인트는 404.

```php
'myOrders' => [
    'index'  => ['get'  => ['permission' => ['web' => 'member']]],
    'cancel' => ['post' => ['permission' => ['web' => 'member']]],
],
```

- **엔드포인트와 HTTP 메서드에 직접 적은 것만** 열린다. `'*'` 에 적으면 404 이고 error 로그가 남는다. 클래스 전체로 열면 물려받은 엔드포인트(삭제·내보내기·복제·선택지 …)까지 회원에게 열리기 때문이다.
- `/api/*`(`web`)만 연다. `/admin/api/*` 의 메뉴 권한 검사는 그대로고 `/app/api/*` 등은 닫혀 있다.
- 회원에게는 메뉴 권한이 없으므로 **행을 거르는 것은 컨트롤러 몫이다.** 관리자 화면의 API 에 적지 말고 회원용 컨트롤러를 따로 만들어 본인 행만 다루게 한다. `index` 의 GET 을 열면 목록과 단건이 함께 열린다.
- `public: true` 와 함께 쓰지 않는다. `/api/*` 는 회원만 받지만 `public` 이 관리자 주소의 검사를 끈다.
- `web` 의 값이 `true`·`false`·`'member'` 가 아니면 `public` 이어도 닫힌다.
- `widgetData` 를 열면 블록이 놓인 화면과 블록이 가리키는 리소스 화면의 `access` 를 함께 본다. 둘 중 하나라도 열 수 없는 회원이면 404.

### 8-4. 사용자 페이지의 로그인·가입·로그아웃 (빌더-201)

화면은 `controllers/web/Auth.php` 와 `views/web/auth/`, 처리는 `/api/auth/*`(`controllers/api/Auth.php`)다. 화면은 폼만 그리고 `public/assets/web/js/auth.js` 가 보낸다(빌더 스크립트를 쓰지 않음).

| `.env` | 결과 |
|---|---|
| `WEB_AUTH_API` 끔(기본) | `/auth/*` 화면은 404. 회원 화면을 거부하면 첫 화면으로 |
| `WEB_AUTH_API=TRUE` | `/auth/login`(`/auth`)·`/auth/logout` 이 열리고, 회원 화면을 거부하면 로그인 화면으로 |
| 위에 더해 `SIGNUP_USER_CD=USR010` | `/auth/signup` 과 로그인 화면의 가입 링크가 열린다 |

이미 설치한 DB 에는 `docs/migrations/2026-12-24-member-grade.sql` 로 `USR010` 을 넣는다. 관리자 화면에 들어갈 등급(`allowedUserCds`)에는 넣지 않고, 메뉴 권한도 주지 않는다.

- **칸**: 로그인은 `web_form_config` 의 `form_login_config`, 가입은 `form_signup_config` 를 화면과 API 가 함께 쓴다. 칸을 더하면 화면과 검사에 같이 생긴다. 그리는 종류는 text·email·tel·password·date·number·checkbox 다. 이메일·전화번호는 환경값 `SYS_USER` 로 뺀다. 약관 동의는 이렇게 더한다:

```php
[
    'field' => 'agree_terms',
    'label' => '이용약관에 동의합니다 (필수)',
    'rules' => 'required|in_list[Y]',
    'form' => true,
    'type' => 'checkbox',
],
```

  체크하면 `Y` 를 보낸다. 라벨은 글자로만 나오므로 약관 링크는 `views/web/auth/signup.php` 에 적는다. 동의한 사실을 남기려면 회원 표에 칸을 만들고 `Model_User` 의 `nullList` 에 넣는다(없는 칸은 저장하지 않는다).
- **돌아갈 주소**: 로그인하지 않아 거부한 화면은 `?return=` 으로 자기 주소를 넘긴다. `get_return_path()` 가 받아들인 사이트 안의 사용자 페이지 경로만 따르고 나머지는 첫 화면으로 간다. 로그인·로그아웃 화면과 다른 플랫폼 주소로는 돌아가지 않는다. 등급이 달라 거부한 화면(403)은 넘기지 않는다.
- **메뉴**: `web_nav_config.php` 의 `menu.links` 에 로그인·가입·로그아웃이 들어 있고 `.env` 값과 화면의 `access` 대로 보인다.
- **로그아웃**: 메뉴에는 `/auth/logout` 을 링크로 건다. 그 화면의 버튼이 POST 로 로그아웃한다. 주소를 여는 것만으로 로그아웃되면 다른 사이트가 이미지 주소 하나로 시킬 수 있다.
- **다른 사이트에서 보낸 요청**: 로그인 전 엔드포인트(auth `none`)의 POST 도 `Origin`(없으면 `Referer`)을 본다. 관리자 로그인도 같다. 둘 다 없는 요청(앱·서버 간 호출)은 받는다. 다른 도메인의 화면에서 부르면 `CORS_ALLOWED_ORIGINS` 에 적는다.
- **요청 제한**: auth `none` 인 엔드포인트는 토큰을 읽지 않으므로 회원 토큰을 붙여 보내도 IP 별로 센다(`limit_always` 가 필요 없다). 화면은 401 을 "요청이 너무 많습니다"로 알린다. 프록시 뒤에 두면 `proxy_ips` 를 맞춰야 방문자마다 따로 세어진다.
- **CAPTCHA**: 템플릿에는 없다. `api/Auth::checkHuman($action)` 이 붙일 자리다. 로그인·가입·찾기 두 가지와 사용자 페이지의 재설정(`resetPassword`)이 지난다. 값은 폼에 칸을 더해 보내고, 틀리면 `response()` 로 끝낸다.
- **자동 로그인**: 화면에 칸이 없다. API 는 `autologin=1` 을 받으므로 쓰려면 `views/web/auth/login.php` 에 체크박스를 넣는다.
- 가입 뒤 바로 로그인되지는 않고 로그인 화면으로 안내한다. 가입 승인을 켠 프로젝트는 승인 안내가 나온다.

### 8-5. 회원의 내 정보·비밀번호 변경·탈퇴 (빌더-206)

화면은 `controllers/web/Myinfo.php` 와 `views/web/myinfo/`, 처리는 `controllers/api/Auth.php` 다. `.env WEB_AUTH_API` 를 켠 프로젝트만 열리고, 메뉴의 "내 정보"는 회원에게만 보인다.

| 화면 | API (POST) | 받는 값 | 횟수 |
|---|---|---|---|
| `/myinfo` | `/api/auth/profile` | `form_myinfo_config` 의 칸(이름·전화번호) | – |
| `/myinfo/password` | `/api/auth/changePassword` | `current_password`·`password`·`password_confirm` | 회원별 300초에 10 |
| `/myinfo/withdraw` | `/api/auth/withdraw` | `current_password` | 회원별 300초에 5 |

- **대상은 언제나 세션의 회원이다.** 요청의 `user_id` 는 보지 않는다. 회원 정보를 JSON 으로 주는 GET 은 없다(화면은 서버가 그린다). 세 API 는 관리자 주소에서 404 다.
- **고칠 칸을 더하는 법**: `web_form_config.php` 의 `form_myinfo_config` 에 한 항목을 더한다. 화면과 검사에 함께 생긴다. 회원 표에 있는 칸이면 `Model_User` 의 `nullList`·`strList` 에도 넣는다(없는 칸은 저장하지 않는다). `max_length` 는 표의 칸 길이로 적는다.

```php
[
    'field' => 'addr1',
    'label' => 'lang:user.addr1',
    'rules' => 'trim|max_length[300]',
    'form' => true,
    'attributes' => ['autocomplete' => 'street-address'],
],
```

  체크박스는 쓸 수 없다(지금 값을 채우지 않고, 끈 값은 요청에 실리지 않는다). 다른 회원과 겹치면 안 되는 칸은 중복 검사를 따로 넣어야 한다.
- **스스로 바꾸지 못하는 칸**(등급·아이디·이메일·비밀번호·승인·탈퇴·API 키 등)은 `form_myinfo_config` 에 적어도 `filter_auth_form()` 이 뺀다. 회원 표에 이런 칸을 더하면 그 목록에도 더한다.
- **이메일**은 보여 주기만 한다. 재설정 링크를 받는 주소라, 열린 세션 하나로 바꾸면 계정을 가져갈 수 있다. 관리자의 내 정보(`api/Users`)와 같은 규칙이다. 열려면 현재 비밀번호와 새 주소의 확인 메일을 함께 요구한다.
- **비밀번호 변경**: 현재 비밀번호를 같은 요청에서 본다(`passwordCheck` 를 지났는지는 보지 않는다). 새 비밀번호의 규칙은 재설정 폼의 것을 쓴다. 바꾸면 토큰과 세션 ID 를 새로 받아 다른 세션이 끊기고, 모든 자동 로그인(이 브라우저 포함)과 남은 재설정 링크가 지워진다.
- **탈퇴**: 비밀번호가 맞으면 `withdraw_yn` 을 `Y` 로 하고 세션·토큰·자동 로그인을 끝낸다. 장바구니(`tbl_cart_item`)도 지운다. 결제 대기 주문은 탈퇴를 저장한 뒤 취소하고 재고를 되돌린다(실패하면 오류 로그만 남기고, 만료될 때 처리된다). 행은 남으므로 같은 아이디·이메일로는 다시 가입하지 못한다. 관리자 화면에 들어가는 등급(`allowedUserCds`)은 403 이고 화면도 없다(마지막 관리자가 사라지지 않게).
- **요청 제한**: `limit_always` 를 적은 엔드포인트는 로그인한 회원이면 회원 번호로 센다. 토큰을 빼고 보내거나 다시 로그인해도 이어진다. 넘으면 401 과 `Retry-After` 를 준다. `auth.js` 는 이 머리말이 없는 401 을 로그인이 풀린 것으로 보고 화면을 다시 연다(`data-auth-member` 를 적은 폼만).
- 이 화면들의 HTML 에는 API 토큰을 넣지 않는다. 요청은 세션 쿠키로 확인한다(`key: false`).

### 8-6. 사용자 페이지의 아이디·비밀번호 찾기와 재설정 (빌더-207)

| 화면 | API (POST) | 받는 값 | 횟수(IP 별) |
|---|---|---|---|
| `/auth/findId` | `/api/auth/findId` | `form_find_id_config` 의 칸(이메일·전화번호) | 60초에 10 |
| `/auth/findPassword` | `/api/auth/findPassword` | `form_find_password_config` 의 칸(아이디·이메일·전화번호) | 300초에 5 |
| `/auth/resetPassword?token=` | `/api/auth/resetPassword` | `token`·`password`·`password_confirm` | 300초에 5 |

**정책: 사용자 페이지는 계정이 있는지 알려 주지 않는다.** 추천안으로 진행한 것이고 사용자의 결정을 기다린다(대시보드 208). 바꾸려면 `controllers/api/Auth.php` 의 `findByMail()`·`findMember()` 를 고친다. 관리자 쪽의 찾기는 전과 같지만, `WEB_AUTH_API` 를 켜면 관리자 화면에 들어가는 등급만 찾는다 — 회원에게도 답하면 이 정책을 돌아가는 길이 된다.

- **여는 조건**(`web_find_enabled()`): `WEB_AUTH_API` 를 켜고, 가입에 이메일을 쓰고, `MAIL_HOST` 와 `APP_URL` 이 있고, `tbl_password_reset` 표가 있을 때. 하나라도 없으면 화면과 API 는 404 이고 로그인 화면의 링크도 없다. 환경값 `PASSWORD_FIND_MODE` 는 보지 않는다. 사용자 페이지는 언제나 재설정 링크만 보내고 가린 비밀번호나 가린 아이디를 보이지 않는다.
- **응답**: 칸의 형식 오류(422)와 횟수 제한(401) 말고는 언제나 같은 200 과 같은 문구다. 없는 계정, 탈퇴·승인 대기 회원, 관리자 등급, 방금 보내서 다시 보내지 않은 경우를 구별할 수 없다.
- **메일이 가는 회원**: 폼에 적은 값이 모두 맞고 탈퇴하지 않은 회원. 승인을 기다리는 회원에게도 간다(로그인은 승인 뒤에 된다). 견주는 칸은 이메일(꼭 있어야 함)·아이디·이름·전화번호 가운데 폼 설정에 있는 것이고, 다른 이름의 칸을 더해도 견주지 않는다. 틀려도 알려 주지 않으므로 전화번호는 숫자만 견준다.
- **관리자 화면에 들어가는 등급**(`allowedUserCds`)에는 보내지 않는다. 사용자 페이지에서 로그인은 되지만 탈퇴처럼 계정을 다루는 일은 관리자 화면의 몫이다. 여기서 보내면 관리자 쪽에서 닫은 재설정을 돌아가는 길이 된다. 요청의 `user_cd` 는 읽지 않는다.
- **같은 회원에게 같은 메일은 60초에 한 번**(아이디 안내와 재설정은 따로 센다. 아이디를 찾고 바로 비밀번호를 찾는 사람을 막지 않으려는 것이다. 감사 지적을 검토하고 정했다): 재설정은 `tbl_password_reset` 의 만든 때, 아이디 안내는 `tbl_user_limits` 의 `mail:find_id` 행으로 본다. 겹쳐 온 요청은 회원 행을 잠가 한 번만 보낸다. 하루에 몇 통까지라는 제한은 없다.
- **응답 시간**: 계정을 찾고 메일을 보내는 일은 응답을 내보낸 뒤에 한다(`MY_Controller_API::sendResponseNow()`). 다 막지는 못한다.
  - PHP-FPM 은 `fastcgi_finish_request()` 로 응답을 끝내므로 차이가 드러나지 않는다.
  - Apache mod_php 는 본문의 길이를 알려 브라우저가 바로 다 받은 것으로 보게 하지만, **연결은 메일을 다 보낸 뒤에 닫힌다.** 소켓이 닫히는 때를 재는 프로그램은 메일을 보냈는지 짐작할 수 있다. 막으려면 FPM 으로 돌리거나 메일을 cron 으로 보내는 발송 대기 표를 만든다.
  - 응답을 모았다가 보내는 프록시가 앞에 있으면 본문도 늦게 갈 수 있다. 그 구성에서 재 본다. HTTP/2 는 확인하지 않았다.
- **링크가 여는 화면**: `api_method_config.php` 의 `password_reset_path`. `['admin' => …, 'web' => …]` 이면 찾기를 부탁한 쪽의 화면이고, 문자열이면 어디서 부탁했든 그 화면이다(전에 문자열로 바꾼 프로젝트는 그대로 된다). 주소의 앞은 `APP_URL` 뿐이다.
- **재설정 토큰**: 메일에만 원문이 있고 DB 에는 해시만 있다. 30분, 한 번만 쓸 수 있고 새로 부탁하면 앞의 것은 못 쓴다. 화면을 여는 것만으로는 쓰이지 않는다. 만료·사용·없는 토큰의 안내는 같다. 화면은 `Referrer-Policy: no-referrer`, `no-store`, `noindex` 다.
  - 주소에 토큰이 있으므로 **웹 서버의 접근 로그에는 남는다.** 쓴 뒤나 30분 뒤에는 소용없는 값이지만, 접근 로그를 바깥으로 보내는 곳에서는 `/auth/resetPassword` 의 쿼리를 뺀다.
- **재설정하면** 그 계정의 세션·자동 로그인·API 토큰이 모두 끝난다. 하나라도 지우지 못하면 비밀번호도 바뀌지 않고 토큰도 남는다.
- **메일**: `views/email/find_id.php`(문구는 `language/*/web/member_lang.php`)와 `views/email/password_reset.php`(관리자와 함께 쓰며 한국어뿐이다). 발송 결과는 `tbl_log_email` 에 받는 주소와 함께 남는다. 본문은 남지 않는다.

### form 설정 해석 (2026-10-26)

API의 `formConfig`도 화면과 같은 `BuilderColumnsTrait::setFormColumn()`으로 해석한다(form·option·list attributes 기본값, `option_field`로 옵션 조회). 다만 서버 검증에 쓰는 `label`(`lang:` 접두어 유지)·`rules`·`errors`·`subtype`은 원래 값을 쓴다. 선택형 항목은 요청마다 옵션을 불러온다.

### 요청 트랜잭션 (2026-10-26)

쓰기 요청(POST·PUT·PATCH·DELETE)은 한 트랜잭션으로 묶인다.

- 시작: RestController가 인증·요청 제한·요청 로그(`rest_logs`)를 마친 뒤 `beforeControllerMethod()`에서 연다(`MY_Builder_API::$useRequestTransaction`, 기본 true). 로그·제한 카운터는 트랜잭션 밖이라 실패 응답에도 남는다.
- 끝: `MY_Controller_API::response()`가 응답 직전 `finishRequestTransaction()` — 2xx·3xx 커밋, 그 밖 롤백. 쿼리가 하나라도 실패했으면 2xx 라도 롤백한다(사용자 로그처럼 곁가지 쿼리도 같다). 그때와 커밋이 실패했을 때는 응답을 버리고 500(`code` 5000)으로 답한다. 직접 부를 때는 돌려주는 값을 본다(false 면 저장되지 않음). 모델 트랜잭션(`MY_Model::addDataPDO` 등)은 그 안에 중첩된다(CI3 트랜잭션 깊이).
- 응답한 뒤에 할 일(메일 발송)이 있으면 `sendResponseNow()` 로 먼저 보낸다. 트랜잭션은 거기서 끝나므로 뒤의 저장은 `beginRequestTransaction()`·`finishRequestTransaction()` 으로 따로 묶고, 마치면 `exit` 한다.
- 응답 없이 끝나면(`show_error`, 치명적 오류) 커밋하지 않은 트랜잭션은 DB 연결이 닫힐 때 롤백된다.
- 빼는 곳: `$noTransactionEndpoints`(기본 `['reset']` — 표를 비우는 초기화), `Setup`(`$useRequestTransaction = false`, DDL). truncate·DDL은 MySQL이 그 자리에서 커밋하므로 묶이지 않는다.
- 되돌릴 수 없는 일(공용 캐시 쓰기, 세션·쿠키 정리, 파일 삭제)은 `$this->afterCommit(function () { … })`로 커밋한 뒤로 미룬다. 롤백하거나 커밋이 실패하면 하지 않고, 요청 트랜잭션이 없으면 바로 한다. 그 안의 오류는 로그만 남기고 응답은 그대로다. 그 안에서 `response()`를 부르지 않는다. `destroyUserData()`·`MenuList::cachingMenu()`·`delFileData()`가 쓴다. 메일처럼 저장된 것을 확인하고 이어서 할 일은 `finishRequestTransaction(200)`이 true 인지 보고 한다(`Auth::requestPasswordReset`).
- 되돌리지 못하는 것: 파일 저장소(업로드·복사), 외부 호출. `delFileData()`의 파일 삭제는 커밋한 뒤에 한다 — 커밋하지 못하면 파일이 남고, 커밋했는데 파일을 지우지 못하면 로그만 남기고 성공으로 답한다(파일 행은 지워졌다). 컨트롤러가 파일을 직접 지우면 `deleteStoredFile($path)`를 쓴다.
- 한 요청 안에서 쿼리가 한 번 실패하면 같은 요청의 이후 모델 쓰기도 실패로 돌아온다(CI3 트랜잭션 상태가 요청 끝까지 유지됨).

### 선택형 값 라벨 (2026-10-28)

- 화면은 목록·상세에서 코드 값을 브라우저가 라벨로 바꿔 보여 준다(`getListOptionLabel`, `formatViewValue`). API 응답 값은 코드 그대로다.
- 외부에서 API를 바로 쓸 때는 `_mode=list|view`와 함께 `_label=1`을 주면, list·view 설정에서 `option_attributes`가 있는 컬럼(없으면 같은 필드의 form 설정 `option_attributes`, 화면 `getListColumns`와 같음)마다 `{필드}_label`을 붙인다. 값은 바꾸지 않는다. option_type `api`·`script`는 서버에서 옵션을 알 수 없어 뺀다.
- 컨트롤러가 `$transTargetKeys['list'|'view']`를 정하면 지금처럼 그 필드의 값을 라벨로 **바꾼다**(화면에서 쓰면 셀·체크박스가 코드 값을 잃으니 주의).
- 옵션은 한 요청 안에서 필드마다 한 번만 만든다(`getCachedOptions`).

### 인증 토큰 유효기간 (2026-10-28)

- 로그인할 때 발급하는 토큰(`user_token`, `MY_Controller::setToken`)은 발급 시각(`created_dt`)부터 유효 시간(초, 0이면 만료 없음)가 지나면 만료된다(`common_helper` `is_token_expired`). 쓰는 동안 늘어나지 않는다(발급 후 고정 시간).
- 유효 시간은 `common_helper` `token_lifetime()`이 시스템 환경값(`tbl_sys_cfg` `SYS_USER_TOKEN_LIFETIME`, 관리자 > 시스템 > 환경값 설정) → `.env` `TOKEN_LIFETIME` → 43200(12시간) 순서로 정한다. 환경값이 비었거나 숫자가 아니면 다음으로 넘어간다(숫자가 아니면 error 로그). 저장할 때 `api/SysCfg`가 0 이상 정수만 받는다. 행은 새 DB 면 `docs/schema/seed.sql`에 있고, 기존 DB 는 `docs/migrations/`를 `2026-11-01-sys-user-category.sql`까지 날짜 순서로 실행한다(`2026-10-28-sys-cfg-token-lifetime.sql`만 실행하면 옛 키 `SYS_AUTH_TOKEN_LIFETIME`이라 읽히지 않는다).
- 값을 바꾸면 다음 요청부터 이미 발급된 토큰에도 적용된다(발급 시각 기준이라 줄이면 바로 만료될 수 있음).
- API: API 키 검사가 켜져 있으면(`rest_enable_keys`, 운영) 만료 토큰은 키가 없는 것과 같다(`RestController::_detect_api_key`).
- 화면: `MY_Builder_WEB` 생성자가 만료를 보면 로그인 값만 지우고(`clearLoginSession`), 자동 로그인 쿠키가 있으면 새 토큰으로 다시 로그인한다. 없으면 "로그인 유효 시간이 지나 로그아웃되었습니다" 후 로그인 화면.
- 다른 곳 로그인으로 토큰이 바뀐 경우(`getSessionTokenState` replaced)는 지금처럼 "다른 곳에서 같은 계정으로 로그인" 안내.

