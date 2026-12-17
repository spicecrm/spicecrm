<?php
namespace SpiceCRM\includes\VoiceOverIP;

class VoiceOverIPCall
{
    public $channel;
    public $direction;
    public $event;
    public $id;
    public $state;
    public $callernumber;
    public $callednumber;
    public $activecallid; // introduced for alcatel
    public $sessionid; // introduced for RingCentral

    public function __construct() {

    }
}
