<?php

// Chat attachments: up to `max_images` photos, or one video, per message. Stored privately.
return [
    'max_images' => 5,
    'image_max_kilobytes' => 5120,
    'video_max_kilobytes' => (int) env('MESSAGE_VIDEO_MAX_KB', 51200),
];
