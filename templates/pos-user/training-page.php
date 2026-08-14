<?php
defined('ABSPATH') || exit;

// Load training data
global $wpdb;
$trainings = $wpdb->get_results(
    "SELECT * FROM wp_global_training_content
    WHERE is_deleted = 0 AND training_status = 1
    ORDER BY training_order ASC, training_id ASC",
    ARRAY_A
);
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đào tạo nhân viên</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&amp;display=swap">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Manrope', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .training-container {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            gap: 20px;
            height: calc(100vh - 40px);
        }

        /* Sidebar */
        .training-sidebar {
            width: 320px;
            background: white;
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            overflow-y: auto;
            flex-shrink: 0;
        }

        .sidebar-header {
            padding: 24px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 16px 16px 0 0;
        }

        .sidebar-header h1 {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .sidebar-header p {
            opacity: 0.9;
            font-size: 14px;
        }

        .training-tabs {
            list-style: none;
        }

        .training-tab-item {
            border-bottom: 1px solid #e5e7eb;
        }

        .tab-trigger {
            width: 100%;
            padding: 16px 24px;
            background: white;
            border: none;
            text-align: left;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.2s;
            font-size: 15px;
            font-weight: 500;
            color: #1f2937;
        }

        .tab-trigger:hover {
            background: #f9fafb;
        }

        .tab-trigger.active {
            background: #eef2ff;
            color: #667eea;
            border-left: 4px solid #667eea;
        }

        .tab-icon {
            width: 32px;
            height: 32px;
            background: #eef2ff;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }

        .tab-trigger.active .tab-icon {
            background: #667eea;
            color: white;
        }

        /* Content Area */
        .training-content {
            flex: 1;
            background: white;
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            overflow-y: auto;
            padding: 32px;
        }

        .content-header {
            margin-bottom: 32px;
            padding-bottom: 24px;
            border-bottom: 2px solid #e5e7eb;
        }

        .content-header h2 {
            font-size: 32px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 8px;
        }

        .content-header .breadcrumb {
            color: #6b7280;
            font-size: 14px;
        }

        /* Lessons Grid */
        .lessons-grid {
            display: grid;
            gap: 24px;
        }

        .lesson-card {
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            overflow: hidden;
            transition: all 0.3s;
        }

        .lesson-card:hover {
            border-color: #667eea;
            box-shadow: 0 8px 24px rgba(102, 126, 234, 0.15);
            transform: translateY(-2px);
        }

        .lesson-header {
            padding: 20px 24px;
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .lesson-number {
            width: 40px;
            height: 40px;
            background: #667eea;
            color: white;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 18px;
        }

        .lesson-title {
            flex: 1;
            font-size: 18px;
            font-weight: 600;
            color: #1f2937;
        }

        .lesson-body {
            padding: 24px;
        }

        /* Video Player */
        .video-container {
            position: relative;
            padding-bottom: 56.25%;
            height: 0;
            overflow: hidden;
            border-radius: 8px;
            margin-bottom: 20px;
            background: #000;
        }

        .video-container iframe {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            border: 0;
        }

        .lesson-description {
            color: #4b5563;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        /* FAQ Section */
        .faq-section {
            margin-top: 24px;
            padding-top: 24px;
            border-top: 2px solid #e5e7eb;
        }

        .faq-header {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 16px;
            font-size: 18px;
            font-weight: 600;
            color: #1f2937;
        }

        .faq-item {
            background: #fffbeb;
            border: 2px solid #fde68a;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 12px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .faq-item:hover {
            border-color: #fbbf24;
            box-shadow: 0 4px 12px rgba(251, 191, 36, 0.2);
        }

        .faq-question {
            font-weight: 600;
            color: #92400e;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .faq-answer {
            color: #78350f;
            line-height: 1.5;
            display: none;
        }

        .faq-item.open .faq-answer {
            display: block;
        }

        .faq-toggle {
            margin-left: auto;
            font-size: 20px;
        }

        /* Resources Section */
        .resources-section {
            margin-top: 24px;
            padding-top: 24px;
            border-top: 2px solid #e5e7eb;
        }

        .resources-header {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 16px;
            font-size: 18px;
            font-weight: 600;
            color: #1f2937;
        }

        .resource-item {
            background: #eff6ff;
            border: 2px solid #bfdbfe;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.2s;
            text-decoration: none;
        }

        .resource-item:hover {
            border-color: #3b82f6;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.2);
            transform: translateX(4px);
        }

        .resource-icon {
            width: 40px;
            height: 40px;
            background: #3b82f6;
            color: white;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .resource-info {
            flex: 1;
        }

        .resource-title {
            font-weight: 600;
            color: #1e40af;
            margin-bottom: 4px;
        }

        .resource-type {
            font-size: 12px;
            color: #60a5fa;
            text-transform: uppercase;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #9ca3af;
        }

        .empty-state svg {
            width: 120px;
            height: 120px;
            margin-bottom: 20px;
            opacity: 0.3;
        }

        /* Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f5f9;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .training-container {
                flex-direction: column;
                height: auto;
            }

            .training-sidebar {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="training-container">
        <!-- Sidebar -->
        <div class="training-sidebar">
            <div class="sidebar-header">
                <h1>📚 Đào tạo</h1>
                <p>Học hỏi và phát triển kỹ năng</p>
            </div>
            <ul class="training-tabs">
                <?php if (empty($trainings)): ?>
                    <li class="training-tab-item">
                        <div style="padding: 24px; text-align: center; color: #9ca3af;">
                            Chưa có bài học nào
                        </div>
                    </li>
                <?php else: ?>
                    <?php foreach ($trainings as $index => $training): ?>
                        <li class="training-tab-item">
                            <button class="tab-trigger <?php echo $index === 0 ? 'active' : ''; ?>"
                                    data-training-id="<?php echo $training['training_id']; ?>">
                                <span class="tab-icon">📖</span>
                                <span><?php echo esc_html($training['training_title']); ?></span>
                            </button>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </div>

        <!-- Content -->
        <div class="training-content">
            <?php if (empty($trainings)): ?>
                <div class="empty-state">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                    </svg>
                    <h3>Chưa có bài học</h3>
                    <p>Vui lòng liên hệ quản lý để thêm nội dung đào tạo</p>
                </div>
            <?php else: ?>
                <?php foreach ($trainings as $index => $training):
                    $structure = json_decode($training['training_structure'], true);
                    $tabs = $structure['tabs'] ?? [];
                ?>
                    <div class="training-content-section"
                         data-training-id="<?php echo $training['training_id']; ?>"
                         style="display: <?php echo $index === 0 ? 'block' : 'none'; ?>;">
                        <div class="content-header">
                            <h2><?php echo esc_html($training['training_title']); ?></h2>
                            <div class="breadcrumb">
                                <?php echo esc_html($training['training_type']); ?> /
                                <?php echo count($tabs); ?> chủ đề
                            </div>
                        </div>

                        <?php foreach ($tabs as $tabIndex => $tab): ?>
                            <div class="tab-section" style="margin-bottom: 48px;">
                                <h3 style="font-size: 24px; font-weight: 700; color: #667eea; margin-bottom: 24px;">
                                    <?php echo esc_html($tab['tab_title']); ?>
                                </h3>

                                <div class="lessons-grid">
                                    <?php foreach ($tab['lessons'] as $lessonIndex => $lesson): ?>
                                        <div class="lesson-card">
                                            <div class="lesson-header">
                                                <div class="lesson-number"><?php echo $lessonIndex + 1; ?></div>
                                                <div class="lesson-title"><?php echo esc_html($lesson['lesson_title']); ?></div>
                                            </div>
                                            <div class="lesson-body">
                                                <?php if (!empty($lesson['youtube_url'])):
                                                    $video_id = '';
                                                    if (preg_match('/[?&]v=([^&]+)/', $lesson['youtube_url'], $matches)) {
                                                        $video_id = $matches[1];
                                                    } elseif (preg_match('/youtu\.be\/([^?]+)/', $lesson['youtube_url'], $matches)) {
                                                        $video_id = $matches[1];
                                                    }
                                                ?>
                                                    <div class="video-container">
                                                        <iframe src="https://www.youtube.com/embed/<?php echo esc_attr($video_id); ?>"
                                                                allowfullscreen></iframe>
                                                    </div>
                                                <?php endif; ?>

                                                <?php if (!empty($lesson['description'])): ?>
                                                    <div class="lesson-description">
                                                        <?php echo nl2br(esc_html($lesson['description'])); ?>
                                                    </div>
                                                <?php endif; ?>

                                                <?php if (!empty($lesson['faqs'])): ?>
                                                    <div class="faq-section">
                                                        <div class="faq-header">
                                                            💡 Câu hỏi thường gặp
                                                        </div>
                                                        <?php foreach ($lesson['faqs'] as $faq): ?>
                                                            <div class="faq-item">
                                                                <div class="faq-question">
                                                                    <span>❓</span>
                                                                    <?php echo esc_html($faq['question']); ?>
                                                                    <span class="faq-toggle">▼</span>
                                                                </div>
                                                                <div class="faq-answer">
                                                                    <?php echo nl2br(esc_html($faq['answer'])); ?>
                                                                </div>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>

                                                <?php if (!empty($lesson['resources'])): ?>
                                                    <div class="resources-section">
                                                        <div class="resources-header">
                                                            📄 Tài liệu tham khảo
                                                        </div>
                                                        <?php foreach ($lesson['resources'] as $resource): ?>
                                                            <a href="<?php echo esc_url($resource['resource_url']); ?>"
                                                               class="resource-item"
                                                               target="_blank">
                                                                <div class="resource-icon">📥</div>
                                                                <div class="resource-info">
                                                                    <div class="resource-title">
                                                                        <?php echo esc_html($resource['resource_title']); ?>
                                                                    </div>
                                                                    <div class="resource-type">
                                                                        <?php echo esc_html($resource['resource_type']); ?>
                                                                    </div>
                                                                </div>
                                                            </a>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Tab switching
        document.querySelectorAll('.tab-trigger').forEach(button => {
            button.addEventListener('click', function() {
                const trainingId = this.dataset.trainingId;

                // Update active tab
                document.querySelectorAll('.tab-trigger').forEach(b => b.classList.remove('active'));
                this.classList.add('active');

                // Show content
                document.querySelectorAll('.training-content-section').forEach(section => {
                    section.style.display = section.dataset.trainingId === trainingId ? 'block' : 'none';
                });
            });
        });

        // FAQ toggle
        document.querySelectorAll('.faq-item').forEach(item => {
            item.addEventListener('click', function() {
                this.classList.toggle('open');
                const toggle = this.querySelector('.faq-toggle');
                toggle.textContent = this.classList.contains('open') ? '▲' : '▼';
            });
        });
    </script>
</body>
</html>
