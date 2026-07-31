import React, { useState } from 'react';

const mockTrainings = [
  {
    id: 1,
    title: 'Hướng dẫn sử dụng POS',
    type: 'Cơ bản',
    tabs: [
      {
        tab_title: 'Bắt đầu sử dụng',
        lessons: [
          { title: 'Đăng nhập hệ thống POS', description: 'Hướng dẫn nhân viên đăng nhập vào hệ thống POS bằng tài khoản cá nhân. Mỗi nhân viên sẽ được cấp một mã đăng nhập riêng.', youtubeId: '', faqs: [{ question: 'Quên mật khẩu thì làm sao?', answer: 'Liên hệ quản lý cửa hàng hoặc bộ phận IT để được cấp lại.' }], resources: [] },
          { title: 'Tạo đơn hàng mới', description: 'Quét barcode hoặc nhập tên sản phẩm để thêm vào giỏ hàng. Chọn khách hàng, áp dụng khuyến mãi (nếu có), sau đó nhấn Thanh toán.', youtubeId: '', faqs: [], resources: [{ title: 'Bảng mã SKU sản phẩm', type: 'PDF' }] },
        ],
      },
      {
        tab_title: 'Nghiệp vụ nâng cao',
        lessons: [
          { title: 'Xử lý hoàn trả hàng', description: 'Mở lịch sử đơn hàng, chọn đơn cần hoàn, tick sản phẩm và số lượng hoàn, nhập lý do rồi xác nhận.', youtubeId: '', faqs: [{ question: 'Có thể hoàn một phần đơn hàng không?', answer: 'Có, bạn chỉ cần chọn sản phẩm và số lượng muốn hoàn.' }], resources: [] },
        ],
      },
    ],
  },
  {
    id: 2,
    title: 'Kỹ năng bán hàng',
    type: 'Kỹ năng mềm',
    tabs: [
      {
        tab_title: 'Tư vấn khách hàng',
        lessons: [
          { title: 'Kỹ năng chào hỏi & tiếp cận', description: 'Luôn mỉm cười, chào hỏi khách trong vòng 5 giây khi họ bước vào cửa hàng. Sử dụng câu hỏi mở để tìm hiểu nhu cầu.', youtubeId: '', faqs: [], resources: [] },
        ],
      },
    ],
  },
];

export default function TrainingPage() {
  const [activeTrainingId, setActiveTrainingId] = useState(mockTrainings[0]?.id);
  const [openFaqIndex, setOpenFaqIndex] = useState(null);
  const activeTraining = mockTrainings.find(t => t.id === activeTrainingId);

  const toggleFaq = (key) => {
    setOpenFaqIndex(prev => prev === key ? null : key);
  };

  return (
    <div className="min-h-full bg-[#f8fafc] p-6 font-sans">
      <h1 className="text-xl font-bold text-[#1e40af] mb-5">Đào tạo nhân viên</h1>

      <div className="flex gap-5" style={{ height: 'calc(100vh - 180px)' }}>
        {/* Sidebar */}
        <div className="w-[320px] bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden flex-shrink-0 flex flex-col">
          <div className="px-6 py-5" style={{ background: 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)' }}>
            <h2 className="text-2xl font-bold text-white m-0 mb-2">📚 Đào tạo</h2>
            <p className="text-white/90 text-sm m-0">Học hỏi và phát triển kỹ năng</p>
          </div>
          <ul className="flex-1 overflow-y-auto m-0 p-0 list-none">
            {mockTrainings.length === 0 ? (
              <li className="px-6 py-6 text-center text-slate-400">Chưa có bài học nào</li>
            ) : (
              mockTrainings.map(t => (
                <li key={t.id} className="border-b border-slate-100 last:border-0">
                  <button
                    className={`w-full text-left px-6 py-4 flex items-center gap-3 transition-all text-[15px] font-medium ${
                      activeTrainingId === t.id
                        ? 'bg-indigo-50 text-indigo-600 border-l-4 border-indigo-500'
                        : 'text-slate-700 hover:bg-slate-50 border-l-4 border-transparent'
                    }`}
                    onClick={() => setActiveTrainingId(t.id)}
                  >
                    <span className={`w-8 h-8 rounded-lg flex items-center justify-center text-lg ${
                      activeTrainingId === t.id ? 'bg-indigo-500 text-white' : 'bg-indigo-50'
                    }`}>📖</span>
                    <span>{t.title}</span>
                  </button>
                </li>
              ))
            )}
          </ul>
        </div>

        {/* Content */}
        <div className="flex-1 bg-white rounded-2xl shadow-sm border border-slate-200 overflow-y-auto p-8">
          {!activeTraining ? (
            <div className="text-center py-16 text-slate-400">
              <div className="text-6xl mb-4 opacity-30">📖</div>
              <h3 className="text-lg font-semibold text-slate-500">Chưa có bài học</h3>
              <p className="text-sm">Vui lòng liên hệ quản lý để thêm nội dung đào tạo</p>
            </div>
          ) : (
            <>
              <div className="mb-8 pb-6 border-b-2 border-slate-200">
                <h2 className="text-3xl font-bold text-slate-800 m-0 mb-2">{activeTraining.title}</h2>
                <div className="text-sm text-slate-500">{activeTraining.type} / {activeTraining.tabs.length} chủ đề</div>
              </div>

              {activeTraining.tabs.map((tab, tabIdx) => (
                <div key={tabIdx} className="mb-12">
                  <h3 className="text-2xl font-bold text-indigo-500 mb-6">{tab.tab_title}</h3>
                  <div className="space-y-6">
                    {tab.lessons.map((lesson, lessonIdx) => (
                      <div key={lessonIdx} className="border-2 border-slate-200 rounded-xl overflow-hidden hover:border-indigo-400 hover:shadow-lg hover:-translate-y-0.5 transition-all">
                        <div className="px-5 py-4 flex items-center gap-3" style={{ background: 'linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%)' }}>
                          <div className="w-10 h-10 bg-indigo-500 text-white rounded-lg flex items-center justify-center font-bold text-lg">{lessonIdx + 1}</div>
                          <div className="text-lg font-semibold text-slate-800">{lesson.title}</div>
                        </div>
                        <div className="p-6">
                          {lesson.youtubeId && (
                            <div className="relative pb-[56.25%] h-0 overflow-hidden rounded-lg mb-5 bg-black">
                              <iframe src={`https://www.youtube.com/embed/${lesson.youtubeId}`} className="absolute inset-0 w-full h-full border-0" allowFullScreen />
                            </div>
                          )}
                          {lesson.description && (
                            <p className="text-slate-600 leading-relaxed mb-5">{lesson.description}</p>
                          )}
                          {lesson.faqs.length > 0 && (
                            <div className="mt-6 pt-6 border-t-2 border-slate-200">
                              <div className="text-lg font-semibold text-slate-800 mb-4 flex items-center gap-2">💡 Câu hỏi thường gặp</div>
                              {lesson.faqs.map((faq, faqIdx) => {
                                const faqKey = `${tabIdx}-${lessonIdx}-${faqIdx}`;
                                return (
                                  <div key={faqIdx}
                                    className="bg-amber-50 border-2 border-amber-200 rounded-lg p-4 mb-3 cursor-pointer hover:border-amber-400 hover:shadow-md transition-all"
                                    onClick={() => toggleFaq(faqKey)}>
                                    <div className="font-semibold text-amber-800 flex items-center gap-2">
                                      <span>❓</span> {faq.question}
                                      <span className="ml-auto text-xl">{openFaqIndex === faqKey ? '▲' : '▼'}</span>
                                    </div>
                                    {openFaqIndex === faqKey && (
                                      <div className="text-amber-900 leading-relaxed mt-2">{faq.answer}</div>
                                    )}
                                  </div>
                                );
                              })}
                            </div>
                          )}
                          {lesson.resources.length > 0 && (
                            <div className="mt-6 pt-6 border-t-2 border-slate-200">
                              <div className="text-lg font-semibold text-slate-800 mb-4 flex items-center gap-2">📄 Tài liệu tham khảo</div>
                              {lesson.resources.map((res, resIdx) => (
                                <div key={resIdx} className="bg-blue-50 border-2 border-blue-200 rounded-lg p-4 mb-3 flex items-center gap-3 hover:border-blue-400 hover:shadow-md hover:translate-x-1 transition-all cursor-pointer">
                                  <div className="w-10 h-10 bg-blue-500 text-white rounded-lg flex items-center justify-center text-xl">📥</div>
                                  <div>
                                    <div className="font-semibold text-blue-800">{res.title}</div>
                                    <div className="text-xs text-blue-400 uppercase">{res.type}</div>
                                  </div>
                                </div>
                              ))}
                            </div>
                          )}
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              ))}
            </>
          )}
        </div>
      </div>
    </div>
  );
}
