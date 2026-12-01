<?php

namespace Mixvoip\AuditBundle\Tests\Unit\Dto;

use Mixvoip\AuditBundle\Dto\Pagination;
use Mixvoip\AuditBundle\Dto\PaginatedResponse;
use PHPUnit\Framework\TestCase;

class PaginationTest extends TestCase
{
    public function testFirstPageWithNextPage(): void
    {
        $pagination = Pagination::create(1, true, '/api/audit-logs', ['limit' => 50]);

        $this->assertNull($pagination->getPrevious());
        $this->assertSame('/api/audit-logs?limit=50&page=2', $pagination->getNext());
    }

    public function testMiddlePage(): void
    {
        $pagination = Pagination::create(3, true, '/api/audit-logs');

        $this->assertSame('/api/audit-logs?page=2', $pagination->getPrevious());
        $this->assertSame('/api/audit-logs?page=4', $pagination->getNext());
    }

    public function testLastPage(): void
    {
        $pagination = Pagination::create(5, false, '/api/audit-logs');

        $this->assertSame('/api/audit-logs?page=4', $pagination->getPrevious());
        $this->assertNull($pagination->getNext());
    }

    public function testSinglePage(): void
    {
        $pagination = Pagination::create(1, false, '/api/audit-logs');

        $this->assertNull($pagination->getPrevious());
        $this->assertNull($pagination->getNext());
    }

    public function testPaginatedResponseCreate(): void
    {
        $data = [['id' => '1'], ['id' => '2']];
        $response = PaginatedResponse::create($data, 2, true, '/audit-logs', ['search' => 'test']);

        $this->assertSame($data, $response->getData());
        $this->assertSame('/audit-logs?search=test&page=1', $response->getPagination()->getPrevious());
        $this->assertSame('/audit-logs?search=test&page=3', $response->getPagination()->getNext());
    }
}
