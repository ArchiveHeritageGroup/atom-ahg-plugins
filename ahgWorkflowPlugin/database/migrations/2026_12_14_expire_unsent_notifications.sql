-- Run once, with the version that starts to send these notices: the ones that
-- piled up before it are old news and went to every account on the site.
UPDATE `ahg_workflow_notification` SET `status` = 'expired', `error_message` = 'Queued before email worked'
WHERE `status` = 'pending';
