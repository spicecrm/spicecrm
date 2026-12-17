<?php
namespace SpiceCRM\includes\Middleware;

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Psr\Http\Message\ResponseInterface;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSHandler;
use SpiceCRM\includes\SpiceSocket\SpiceSocket;
use SpiceCRM\includes\WebHook\WebHook;
use SpiceCRM\modules\Emails\EmailTransactionHandler;

class TransactionMiddleware
{
    /**
     * number of requests currently handled inside the transaction, above 1 for in process sub requests such as AI agent tool calls
     */
    private static int $depth = 0;

    /**
     * true when every change of the current request is discarded at its end
     */
    private static bool $isReadOnly = false;

    /**
     * puts the current request in read only mode: at its end the database changes are rolled back and the queued full text indexing, socket events, webhooks and emails are discarded instead of committed
     * @return void
     */
    public static function setReadOnly(): void
    {
        self::$isReadOnly = true;
    }

    /**
     * true if the current request is in read only mode
     * @return bool
     */
    public static function isReadOnly(): bool
    {
        return self::$isReadOnly;
    }

    /**
     * runs the request in one transaction; a sub request handled in process joins the transaction of its outer request instead of committing on its own
     * @param Request $request
     * @param RequestHandler $handler
     * @return ResponseInterface
     * @throws DatabaseException
     */
    public function __invoke(Request $request, RequestHandler $handler): ResponseInterface {
        if (self::$depth > 0) {
            self::$depth++;
            try {
                return $handler->handle($request);
            } finally {
                self::$depth--;
            }
        }

        self::$depth++;
        try {
            return $this->handleInTransaction($request, $handler);
        } finally {
            self::$depth--;
        }
    }

    /**
     * runs the request in a new transaction and commits it, rolling back the database on a database error
     * @param Request $request
     * @param RequestHandler $handler
     * @return ResponseInterface
     * @throws DatabaseException
     */
    private function handleInTransaction(Request $request, RequestHandler $handler): ResponseInterface {
        // start the DB Transaction
        $this->startTransaction();
        // start the FTS Transaction
        SpiceFTSHandler::getInstance()->startTransaction();
        // start the Webhook Transaction
        WebHook::getInstance()->startTransaction();
        // if we have a socket start the Socket Transaction
        if (class_exists(SpiceSocket::class)) {
            SpiceSocket::getInstance()->startTransaction();
        }

        EmailTransactionHandler::getInstance()->startTransaction();

        try {
            $response = $handler->handle($request);

            if (self::$isReadOnly) {
                $this->discardTransaction();
                return $response;
            }

            $this->commitTransaction();
            EmailTransactionHandler::getInstance()->commitTransaction();
            $this->commitFts();
            WebHook::getInstance()->commitTransaction();
            if (class_exists(SpiceSocket::class)) {
                SpiceSocket::getInstance()->commitTransaction();
            }

            return $response;
        } catch (DatabaseException $e) {
            $this->rollbackTransaction();
            throw $e;
        }
    }

    /**
     * Starts the DB transaction before the script is executed.
     */
    public function startTransaction() {
        DBManagerFactory::getInstance()->transactionStart();
    }

    /**
     * Commits the DB transaction after successfully executing the script.
     */
    public function commitTransaction() {
        DBManagerFactory::getInstance()->transactionCommit();
    }

    /**
     * Rolls back the DB transaction in case of DB errors during the execution of the script.
     */
    public function rollbackTransaction() {
        DBManagerFactory::getInstance()->transactionRollback();
    }

    /**
     * Rolls back the DB transaction and the queued full text indexing and socket events of a read only request; webhooks and emails are only sent on commit, so they are dropped
     * @return void
     */
    private function discardTransaction(): void
    {
        $this->rollbackTransaction();
        SpiceFTSHandler::getInstance()->rollbackTransaction();
        if (class_exists(SpiceSocket::class)) {
            SpiceSocket::getInstance()->rollbackTransaction();
        }
    }

    /**
     * Commits FTS after successfully executing the script.
     */
    private function commitFts() {
        SpiceFTSHandler::getInstance()->commitTransaction();
    }


}