<?php

return [

    'labels' => [
        'message_no' => 'N° du message',
        'request_id' => 'ID de la requête',
        'retry' => 'Réessayer',
        'reload' => 'Recharger la page',
        'check_status' => 'Vérifier le statut',
        'go_home' => 'Retour en lieu sûr',
        'go_back' => 'Retour',
        'go_dashboard' => 'Aller au tableau de bord',
        'contact_support' => 'Contacter le support',
        'copy_detail' => 'Copier les détails',
        'copied' => 'Copié',
        'view_more' => 'Voir plus',
        'view_less' => 'Voir moins',
        'technical_detail' => 'Détail technique',
        'stack_trace' => 'Pile d\'appels',
        'diagnosis' => 'Diagnostic',
        'system_response' => 'Réponse du système',
        'procedure' => 'Que faire',
        'note' => 'Remarque',
        'security' => 'Sécurité',
        'status' => 'Statut',
        'guard' => 'Guard',
        'account' => 'Compte',
        'roles' => 'Vos rôles',
        'reason' => 'Raison',
        'support_prompt' => 'Besoin d\'aide ? Contactez le',
        'support_word' => 'support',
    ],

    '500' => [
        'title' => 'Une erreur est survenue',
        'body' => 'Une erreur inattendue a interrompu votre requête.',
        'diagnosis' => 'L\'application a rencontré une erreur inattendue lors du traitement de votre requête.',
        'response' => 'Aucune donnée n\'a été enregistrée : l\'opération a été annulée en toute sécurité.',
        'procedure' => 'Réessayez dans quelques instants. Si le problème persiste, copiez le numéro du message ci-dessous et transmettez-le au support.',
    ],

    '403' => [
        'title' => 'Accès refusé',
        'body' => 'Vous n\'êtes pas autorisé à accéder à cette ressource. L\'accès a été refusé en raison d\'une règle de sécurité ou de privilèges insuffisants.',
        'note' => 'Besoin d\'accéder à cette ressource ? Demandez les autorisations nécessaires à votre administrateur.',
    ],

    '404' => [
        'title' => 'Page introuvable',
        'body' => 'La page que vous recherchez a été déplacée, supprimée ou l\'adresse est incorrecte. Vérifiez l\'URL ou revenez en lieu sûr.',
    ],

    '419' => [
        'title' => 'Votre session a expiré',
        'body' => 'Votre session a expiré pour des raisons de sécurité après une période d\'inactivité. Connectez-vous à nouveau pour reprendre là où vous vous étiez arrêté.',
        'relogin' => 'Se reconnecter',
        'note' => 'Les sessions expirent automatiquement afin de protéger votre compte contre tout accès non autorisé.',
    ],

    '503' => [
        'title' => 'Maintenance en cours',
        'body' => 'Le système est temporairement indisponible en raison d\'une opération de maintenance ou d\'une forte charge. Nous mettons tout en œuvre pour rétablir le service dans les meilleurs délais.',
        'eta' => 'Retour estimé dans :seconds s',
        'note' => 'Une maintenance planifiée est en cours. Vos données sont en sécurité et le service sera de nouveau disponible prochainement.',
    ],

];
