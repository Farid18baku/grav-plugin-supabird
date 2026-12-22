<?php
namespace Grav\Plugin\SupaBird;

class ApiException extends \RuntimeException
{
    private $status;
    private $errorCode;

    public function __construct($message, $status = 0, $errorCode = 'error')
    {
        parent::__construct($message);
        $this->status = (int) $status;
        $this->errorCode = (string) $errorCode;
    }

    public function getStatus()
    {
        return $this->status;
    }

    public function getErrorCode()
    {
        return $this->errorCode;
    }
}
