<?php
/**
 * -------------------------------------------------------------------------
 * Wikit Semantics plugin for GLPI
 * Copyright (C) 2026 by the Wikit Development Team.
 * -------------------------------------------------------------------------
 */


Session::checkRight("plugin_wikitsemantics_configs", READ);

if (isset($_POST['ticketId'])) {
    $ticketId = filter_var($_POST['ticketId'], FILTER_VALIDATE_INT);
   if ($ticketId === false || $ticketId <= 0) {
       throw new \Glpi\Exception\Http\BadRequestHttpException(__('Invalid ticket ID', 'wikitsemantics'));
   }

    // Validate function identifiers (used only for identifying the context)
    $allowedCloseFunctions = ['closeFollowup', 'closeSolution', 'closeTask'];
    $allowedAnswerFunctions = ['addAnswerFollowup', 'addAnswerSolution', 'addAnswerTask'];

    $closeFunction = $_POST['close'] ?? '';
    $answerFunction = $_POST['answer'] ?? '';

   if (!in_array($closeFunction, $allowedCloseFunctions, true)) {
       throw new \Glpi\Exception\Http\BadRequestHttpException(__('Invalid close function', 'wikitsemantics'));
   }

   if (!in_array($answerFunction, $allowedAnswerFunctions, true)) {
       throw new \Glpi\Exception\Http\BadRequestHttpException(__('Invalid answer function', 'wikitsemantics'));
   }

    // Map function names to item types for data attributes
    $itemTypeMap = [
        'closeFollowup' => 'followup',
        'closeSolution' => 'solution',
        'closeTask' => 'task',
        'addAnswerFollowup' => 'followup',
        'addAnswerSolution' => 'solution',
        'addAnswerTask' => 'task'
    ];

    $itemType = $itemTypeMap[$answerFunction] ?? 'followup';

    // Verify user has access to this specific ticket (horizontal access control)
    $ticket = new Ticket();
    if (!$ticket->getFromDB($ticketId)) {
        throw new \Glpi\Exception\Http\NotFoundHttpException(__('Ticket not found', 'wikitsemantics'));
    }

    if (!$ticket->canViewItem()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException(__('Access denied', 'wikitsemantics'));
    }

    $generateAnswer = new PluginWikitsemanticsGenerateAnswer();
    // Whole conversation of the ticket (private notes included when the user can see them), as context for the application
    $ticketContent = $generateAnswer->getTicketConversation($ticketId);

    if (!$ticketContent) {
        echo "<div id='divanswer'>";
        echo "<p>" . __(
            'GLPI encountered a problem connecting to the Wikit Semantics application. Please try again later.',
            'wikitsemantics'
        ) . "</p>";
        echo "</div>";
        echo Html::submit(
            __('Close', 'wikitsemantics'),
            [
                'id' => 'btnClose',
                'class' => 'btn btn-secondary',
                'data-bs-dismiss' => 'modal',
            ]
        );
    } else {
        // Release the session lock: the other requests of the user must not wait for the API answer
        Session::writeClose();

        $config = PluginWikitsemanticsConfig::getConfig();
        $apiResult = $config->getAPIAnswer(['query' => $ticketContent]);

       if ($apiResult) {
           $answer = Glpi\RichText\RichText::getSafeHtml(nl2br($apiResult['answer']));
           // Without queryId, no Sources button: quoted sources are not available for the workflow applications
           $queryId = $config->hasQuotedSources() ? ($apiResult['queryId'] ?? '') : '';

           echo "<div id='divanswer'>";
           echo $answer;
           echo "</div>";

          if (!empty($queryId)) {
              echo "<input type='hidden' id='wikitsemantics-query-id' value='" . htmlspecialchars($queryId, ENT_QUOTES, 'UTF-8') . "'>";
          }

           $resultData = json_encode(['content' => $answer]);
           $encodedResult = base64_encode($resultData);

           echo Html::submit(
               __('Add to ticket', 'wikitsemantics'),
               [
                   'id' => 'btnAddAnswer',
                   'data-answer-content' => $encodedResult,
                   'data-item-type' => $itemType,
                   'data-bs-dismiss' => 'modal',
                   'class' => 'btn btn-primary btn-wikitsemantics-add',
               ]
           );
           echo Html::submit(
               __('Close', 'wikitsemantics'),
               [
                   'id' => 'btnClose',
                   'class' => 'btn btn-secondary',
                   'data-bs-dismiss' => 'modal',
               ]
           );
       } else {
           echo "<div id='divanswer'>";
           echo "<p>" . __(
               'GLPI encountered a problem connecting to the Wikit Semantics application. Please try again later.',
               'wikitsemantics'
           ) . "</p>";
           echo "</div>";
           echo Html::submit(
               __('Close', 'wikitsemantics'),
               [
                   'id' => 'btnClose',
                   'class' => 'btn btn-secondary',
                   'data-bs-dismiss' => 'modal',
               ]
           );
       }
    }
}
