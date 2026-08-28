/**
 * TGS Barcode Scanner - Hybrid Engine
 * Optimized for EAN-13 and Code 128 scanning on iOS and Android
 * iOS: Force ZXing for better Code 128 support
 */

window.TGSBarcodeScanner = window.TGSBarcodeScanner || class TGSBarcodeScanner {
    constructor(options = {}) {
        this.options = {
            containerId: options.containerId || 'barcode-scanner',
            onSuccess: options.onSuccess || ((code) => console.log('Scanned:', code)),
            onError: options.onError || ((err) => console.error(err)),
            onStatusChange: options.onStatusChange || (() => {})
        };

        this.codeReader = null;
        this.detector = null;
        this.videoElement = null;
        this.stream = null;
        this.isScanning = false;
        this.isIOS = /iPhone|iPad|iPod/i.test(navigator.userAgent);
        this.wasmScanTimer = null;
        this.wasmScanBusy = false;
        this.wasmCanvas = null;
    }

    updateStatus(status, message) {
        if (this.options.onStatusChange) {
            this.options.onStatusChange(status, message);
        }
    }

    async start() {
        if (this.isScanning) return;

        // iOS: Luôn dùng ZXing vì BarcodeDetector native không đọc tốt Code 128
        // Android: Dùng native BarcodeDetector nếu có (nhanh hơn)
        const hasNative = 'BarcodeDetector' in window;
        
        if (hasNative && !this.isIOS) {
            await this.startNative();
        } else {
            // iOS gets ZXing-C++ through WebAssembly. Android remains on the
            // existing native/ZXing path above unchanged.
            if (this.isIOS) {
                await this.startIOSWasm();
            } else {
                await this.startZXing();
            }
        }
    }

    async startIOSWasm() {
        this.updateStatus('starting', 'Đang khởi động scanner...');

        try {
            if (!window.ZXingWASM || typeof window.ZXingWASM.readBarcodes !== 'function') {
                throw new Error('ZXing-WASM library not loaded');
            }
            if (typeof window.ZXingWASM.prepareZXingModule === 'function') {
                await window.ZXingWASM.prepareZXingModule({ fireImmediately: true });
            }

            const container = document.getElementById(this.options.containerId);
            if (!container) throw new Error('Scanner container not found');
            container.innerHTML = '';
            this.addScanOverlay(container);

            const video = document.createElement('video');
            video.id = 'tgs-ios-wasm-video';
            video.style.width = '100%';
            video.style.height = '100%';
            video.style.objectFit = 'cover';
            video.autoplay = true;
            video.muted = true;
            video.playsInline = true;
            video.setAttribute('playsinline', 'true');
            container.insertBefore(video, container.firstChild);
            this.videoElement = video;

            this.stream = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1920, min: 1280 },
                    height: { ideal: 1080, min: 720 },
                    frameRate: { ideal: 30, max: 30 },
                    focusMode: { ideal: 'continuous' }
                }
            });
            video.srcObject = this.stream;
            await video.play();
            this.isScanning = true;
            this.updateStatus('scanning', 'Đang quét...');
            this.scanIOSWasmFrame();
        } catch (err) {
            console.error('iOS ZXing-WASM scanner error:', err);
            this.updateStatus('error', err.message || 'Không thể mở camera');
            this.options.onError(err.message);
            this.isScanning = false;
        }
    }

    async scanIOSWasmFrame() {
        if (!this.isScanning || !this.videoElement || this.wasmScanBusy) return;
        const video = this.videoElement;
        const sourceWidth = video.videoWidth;
        const sourceHeight = video.videoHeight;
        if (!sourceWidth || !sourceHeight) {
            this.wasmScanTimer = setTimeout(() => this.scanIOSWasmFrame(), 120);
            return;
        }

        this.wasmScanBusy = true;
        try {
            // 1280px keeps EAN-13 detail while avoiding excessive ImageData
            // allocation on older iPhones.
            const scale = Math.min(1, 1280 / sourceWidth);
            const width = Math.max(1, Math.round(sourceWidth * scale));
            const height = Math.max(1, Math.round(sourceHeight * scale));
            const canvas = this.wasmCanvas || document.createElement('canvas');
            this.wasmCanvas = canvas;
            canvas.width = width;
            canvas.height = height;
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(video, 0, 0, width, height);

            const results = await window.ZXingWASM.readBarcodes(
                ctx.getImageData(0, 0, width, height),
                {
                    formats: ['EAN13', 'EAN8', 'UPCA', 'UPCE', 'Code128', 'Code39', 'ITF', 'Codabar'],
                    tryHarder: true,
                    maxNumberOfSymbols: 1
                }
            );
            const result = results && results[0];
            if (result && result.text && String(result.text).length >= 3) {
                this.handleSuccess(result.text, result.format || result.symbology || 'BARCODE');
            }
        } catch (err) {
            // A failed frame is normal during live scanning; keep the loop.
        } finally {
            this.wasmScanBusy = false;
            if (this.isScanning) {
                this.wasmScanTimer = setTimeout(() => this.scanIOSWasmFrame(), 80);
            }
        }
    }

    async startNative() {
        this.updateStatus('starting', 'Đang khởi động scanner...');
        
        try {
            const formats = await BarcodeDetector.getSupportedFormats();
            if (formats.length === 0) throw new Error('No formats available');
            
            // Hỗ trợ nhiều format barcode hơn
            const supportedFormats = ['ean_13', 'ean_8', 'code_128', 'code_39', 'qr_code'].filter(f => formats.includes(f));
            this.detector = new BarcodeDetector({ formats: supportedFormats.length > 0 ? supportedFormats : formats });

            const container = document.getElementById(this.options.containerId);
            container.innerHTML = '';
            
            this.videoElement = document.createElement('video');
            this.videoElement.style.width = '100%';
            this.videoElement.style.height = '100%';
            this.videoElement.style.objectFit = 'cover';
            this.videoElement.autoplay = true;
            this.videoElement.muted = true;
            this.videoElement.playsInline = true;
            this.videoElement.setAttribute('playsinline', 'true');
            container.appendChild(this.videoElement);
            
            this.addScanOverlay(container);
            this.updateStatus('starting', 'Đang mở camera...');

            const constraints = {
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1920 }, 
                    height: { ideal: 1080 }
                }
            };

            this.stream = await navigator.mediaDevices.getUserMedia(constraints);
            this.videoElement.srcObject = this.stream;
            await this.videoElement.play();

            this.isScanning = true;
            this.updateStatus('scanning', 'Đang quét...');
            this.scanNativeLoop();

        } catch (err) {
            console.error(err);
            await this.startZXing(); 
        }
    }

    async scanNativeLoop() {
        if (!this.isScanning) return;

        try {
            if (this.videoElement.readyState === 4) {
                const barcodes = await this.detector.detect(this.videoElement);
                if (barcodes.length > 0) {
                    const code = barcodes[0].rawValue;
                    // Chấp nhận mọi mã có độ dài >= 3
                    if (code && code.length >= 3) {
                         this.handleSuccess(code, barcodes[0].format);
                    }
                }
            }
        } catch (e) {
            // Ignore frame errors
        }

        if (this.isScanning) {
            requestAnimationFrame(() => this.scanNativeLoop());
        }
    }

    async startZXing() {
        this.updateStatus('starting', 'Đang khởi động scanner...');

        try {
            if (typeof ZXing === 'undefined') {
                throw new Error('ZXing library not loaded');
            }

            const hints = new Map();
            // Hỗ trợ nhiều loại barcode cho mã định danh
            // Ưu tiên CODE_128 lên đầu cho mã kiểu tgs_975230276
            hints.set(ZXing.DecodeHintType.POSSIBLE_FORMATS, [
                ZXing.BarcodeFormat.CODE_128,  // Ưu tiên Code 128 cho mã TGS
                ZXing.BarcodeFormat.EAN_13,
                ZXing.BarcodeFormat.EAN_8,
                ZXing.BarcodeFormat.CODE_39,
                ZXing.BarcodeFormat.QR_CODE,
                ZXing.BarcodeFormat.DATA_MATRIX,
                ZXing.BarcodeFormat.ITF,
                ZXing.BarcodeFormat.CODABAR
            ]);
            hints.set(ZXing.DecodeHintType.TRY_HARDER, true);
            hints.set(ZXing.DecodeHintType.CHARACTER_SET, 'UTF-8');

            this.codeReader = new ZXing.BrowserMultiFormatReader(hints);
            
            const container = document.getElementById(this.options.containerId);
            container.innerHTML = '';
            
            const videoId = 'tgs-zxing-video';
            const video = document.createElement('video');
            video.id = videoId;
            video.style.width = '100%';
            video.style.height = '100%';
            video.style.objectFit = 'cover';
            video.setAttribute('playsinline', 'true');
            video.setAttribute('autoplay', 'true');
            video.muted = true;
            container.appendChild(video);
            
            this.addScanOverlay(container);

            this.isScanning = true;
            this.updateStatus('starting', 'Đang mở camera...');

            // iOS cần resolution cao hơn để đọc Code 128 chính xác
            const videoConstraints = this.isIOS ? {
                facingMode: { exact: 'environment' },
                width: { ideal: 1920, min: 1280 },
                height: { ideal: 1080, min: 720 },
                focusMode: { ideal: 'continuous' },
                exposureMode: { ideal: 'continuous' }
            } : {
                facingMode: { ideal: 'environment' },
                width: { ideal: 1280 },
                height: { ideal: 720 }
            };

            // Thử dùng getUserMedia trực tiếp thay vì listVideoInputDevices (fix lỗi HTTP/IP)
            let selectedDeviceId = undefined;
            
            try {
                // Thử enumerate devices nếu được hỗ trợ (không bắt buộc)
                if (navigator.mediaDevices && navigator.mediaDevices.enumerateDevices && !this.isIOS) {
                    const devices = await navigator.mediaDevices.enumerateDevices();
                    const videoDevices = devices.filter(d => d.kind === 'videoinput');
                    
                    if (videoDevices.length > 0) {
                        // Tìm camera sau
                        const backCamera = videoDevices.find(device => 
                            device.label.toLowerCase().includes('back') || 
                            device.label.toLowerCase().includes('sau') ||
                            device.label.toLowerCase().includes('environment') ||
                            device.label.toLowerCase().includes('rear')
                        );
                        if (backCamera) {
                            selectedDeviceId = backCamera.deviceId;
                        } else if (videoDevices.length > 1) {
                            // Thường camera sau là cái cuối
                            selectedDeviceId = videoDevices[videoDevices.length - 1].deviceId;
                        } else {
                            selectedDeviceId = videoDevices[0].deviceId;
                        }
                    }
                }
            } catch (enumErr) {
                console.warn('Cannot enumerate devices, will use facingMode instead:', enumErr);
                // Không sao, sẽ dùng constraints thay thế
            }

            // Nếu không lấy được deviceId hoặc là iOS, dùng decodeFromConstraints với facingMode
            if (!selectedDeviceId || this.isIOS) {
                const constraints = {
                    video: videoConstraints
                };
                
                await this.codeReader.decodeFromConstraints(
                    constraints,
                    videoId,
                    (result, err) => {
                        if (result) {
                            const text = result.getText();
                            // Chấp nhận nhiều loại barcode hơn (không chỉ EAN-13)
                            if (text && text.length >= 3) {
                                this.handleSuccess(text, result.getBarcodeFormat ? result.getBarcodeFormat().toString() : 'BARCODE');
                            }
                        }
                    }
                );
            } else {
                await this.codeReader.decodeFromVideoDevice(
                    selectedDeviceId, 
                    videoId, 
                    (result, err) => {
                        if (result) {
                            const text = result.getText();
                            // Chấp nhận nhiều loại barcode hơn
                            if (text && text.length >= 3) {
                                this.handleSuccess(text, result.getBarcodeFormat ? result.getBarcodeFormat().toString() : 'BARCODE');
                            }
                        }
                    }
                );
            }
             
            this.updateStatus('scanning', 'Đang quét...');

        } catch (err) {
            console.error('Scanner error:', err);
            this.updateStatus('error', err.message || 'Không thể mở camera. Vui lòng cấp quyền camera.');
            this.options.onError(err.message);
            this.isScanning = false;
        }
    }

    handleSuccess(text, format) {
        if (!this.isScanning) return;
        this.flashEffect();
        this.options.onSuccess({ text, format });
    }

    stop() {
        this.isScanning = false;

        if (this.wasmScanTimer) {
            clearTimeout(this.wasmScanTimer);
            this.wasmScanTimer = null;
        }
        this.wasmScanBusy = false;
        
        if (this.stream) {
            this.stream.getTracks().forEach(track => track.stop());
            this.stream = null;
        }

        if (this.codeReader) {
            this.codeReader.reset();
            this.codeReader = null;
        }

        this.updateStatus('stopped', 'Đã tắt camera');
    }

    async scanStaticImage(file) {
        try {
            if (typeof ZXing === 'undefined') throw new Error('ZXing not loaded');

            const hints = new Map();
            // Ưu tiên Code 128 cho mã TGS
            hints.set(ZXing.DecodeHintType.POSSIBLE_FORMATS, [
                ZXing.BarcodeFormat.CODE_128,
                ZXing.BarcodeFormat.EAN_13,
                ZXing.BarcodeFormat.EAN_8,
                ZXing.BarcodeFormat.CODE_39,
                ZXing.BarcodeFormat.QR_CODE,
                ZXing.BarcodeFormat.DATA_MATRIX,
                ZXing.BarcodeFormat.ITF,
                ZXing.BarcodeFormat.CODABAR
            ]);
            hints.set(ZXing.DecodeHintType.TRY_HARDER, true);
            hints.set(ZXing.DecodeHintType.CHARACTER_SET, 'UTF-8');
            
            const reader = new ZXing.BrowserMultiFormatReader(hints);
            const imageUrl = URL.createObjectURL(file);
            const result = await reader.decodeFromImageUrl(imageUrl);
            URL.revokeObjectURL(imageUrl);

            if (result) {
                this.handleSuccess(result.getText(), result.getBarcodeFormat());
            }

        } catch (err) {
            this.updateStatus('error', 'Không đọc được mã trong ảnh');
            setTimeout(() => this.updateStatus('scanning', 'Đang quét...'), 3000);
        }
    }

    addScanOverlay(container) {
        const overlay = document.createElement('div');
        overlay.style.position = 'absolute';
        overlay.style.top = '0';
        overlay.style.left = '0';
        overlay.style.width = '100%';
        overlay.style.height = '100%';
        overlay.style.pointerEvents = 'none'; 
        overlay.innerHTML = `
            <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); 
                        width: 80%; height: 30%; border: 2px solid #00ff00; box-shadow: 0 0 20px rgba(0,255,0,0.5);">
            </div>
            <div style="position: absolute; top: 15%; left: 0; width: 100%; text-align: center; color: white; text-shadow: 1px 1px 2px black; pointer-events: none;">
                <p style="margin: 0; font-size: 14px;">Mẹo: Xoay dọc mã nếu khó quét 🔄</p>
            </div>
            <div style="position: absolute; bottom: 20px; left: 0; width: 100%; text-align: center; pointer-events: auto; display: flex; justify-content: center; gap: 10px;">
                 <button id="btn-restart-cam" class="btn btn-secondary" style="padding: 10px; border-radius: 50%; width: 45px; height: 45px; display: flex; align-items: center; justify-content: center;">
                    🔄
                </button>
                <button id="btn-snapshot-scan" class="btn btn-primary" style="padding: 10px 20px; font-size: 16px; border-radius: 30px; box-shadow: 0 4px 10px rgba(0,0,0,0.3);">
                    📸 Chụp ảnh
                </button>
                <input type="file" id="snapshot-input" accept="image/*" capture="environment" style="display: none;">
            </div>
        `;
        container.appendChild(overlay);

        const btn = document.getElementById('btn-snapshot-scan');
        const input = document.getElementById('snapshot-input');
        const btnRestart = document.getElementById('btn-restart-cam');
        
        if (btn && input) {
            btn.addEventListener('click', () => input.click());
            input.addEventListener('change', async (e) => {
                if (e.target.files && e.target.files.length > 0) {
                    this.updateStatus('analyzing', 'Đang xử lý ảnh...');
                    await this.scanStaticImage(e.target.files[0]);
                    input.value = '';
                }
            });
        }
        
        if (btnRestart) {
            btnRestart.addEventListener('click', async () => {
                this.updateStatus('starting', 'Đang lấy nét lại...');
                await this.stop();
                setTimeout(() => this.start(), 500);
            });
        }
    }

    flashEffect() {
        const container = document.getElementById(this.options.containerId);
        if (container) {
            const flash = document.createElement('div');
            flash.style.position = 'absolute';
            flash.style.top = '0';
            flash.style.left = '0';
            flash.style.width = '100%';
            flash.style.height = '100%';
            flash.style.backgroundColor = 'white';
            flash.style.opacity = '0.8';
            flash.style.transition = 'opacity 0.2s';
            flash.style.zIndex = '100';
            container.appendChild(flash);
            setTimeout(() => { flash.style.opacity = '0'; setTimeout(() => flash.remove(), 200); }, 50);
        }
    }
};
