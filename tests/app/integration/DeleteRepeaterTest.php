<?php
/**
 * 반복 줄 삭제를 구현하지 않은 API 는 지웠다고 답하지 않는다 (빌더-239)
 */
class DeleteRepeaterTest extends ApiTestCase
{
    public function testDefaultDoesNotReportSuccess(): void
    {
        TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, created_id) VALUES ('시험', 'BRD001', 1)");
        $id = (int)TestDb::conn()->insert_id;
        $response = $this->systemAdmin()->request('PATCH', "/admin/api/boards/deleteRepeater/$id", ['item_id' => '1']);
        $this->assertSame(400, $response->status, $response->body);
        $this->assertFalse($response->json['status']);
        $this->assertStringContainsString('지우지 못했습니다', $response->json['msg']);
    }
}
