/**
 * TGS Barcode Scanner - Hybrid Engine
 * Optimized for EAN-13 scanning on iOS and Android
 */

class TGSBarcodeScanner {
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
    }

    updateStatus(status, message) {
        if (this.options.onStatusChange) {
            this.options.onStatusChange(status, message);
        }
    }

    async start() {
        if (this.isScanning) return;

        const hasNative = 'BarcodeDetector' in window;
        
        if (hasNative) {
            await this.startNative();
        } else {
            await this.startZXing();
        }
    }

    async startNative() {
        const isIOS = /iPhone|iPad|iPod/i.test(navigator.userAgent);
        this.updateStatus('starting', 'Đang khởi động scanner...');
        
        try {
            const formats = await BarcodeDetector.getSupportedFormats();
            if (formats.length === 0) throw new Error('No formats available');
            
            this.detector = new BarcodeDetector({ formats: ['ean_13'] });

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
                    width: { ideal: isIOS ? 1080 : 1920 }, 
                    height: { ideal: isIOS ? 1080 : 1080 }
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
                    if (code.length === 13) {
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
            hints.set(ZXing.DecodeHintType.POSSIBLE_FORMATS, [ZXing.BarcodeFormat.EAN_13]);
            hints.set(ZXing.DecodeHintType.TRY_HARDER, true);

            this.codeReader = new ZXing.BrowserMultiFormatReader(hints);
            
            const container = document.getElementById(this.options.containerId);
            container.innerHTML = '';
            
            const videoId = 'tgs-zxing-video';
            const video = document.createElement('video');
            video.id = videoId;
            video.style.width = '100%';
            video.style.height = '100%';
            video.style.objectFit = 'cover';
            container.appendChild(video);
            
            this.addScanOverlay(container);

            const videoInputDevices = await this.codeReader.listVideoInputDevices();
            let selectedDeviceId = videoInputDevices[0].deviceId;
            const backCamera = videoInputDevices.find(device => 
                device.label.toLowerCase().includes('back') || 
                device.label.toLowerCase().includes('sau') ||
                device.label.toLowerCase().includes('environment')
            );
            if (backCamera) selectedDeviceId = backCamera.deviceId;
            else if (videoInputDevices.length > 1) selectedDeviceId = videoInputDevices[videoInputDevices.length - 1].deviceId;

            this.isScanning = true;
            this.updateStatus('starting', 'Đang mở camera...');

            await this.codeReader.decodeFromVideoDevice(
                selectedDeviceId, 
                videoId, 
                (result, err) => {
                    if (result) {
                        const text = result.getText();
                        if (text.length === 13 && /^\d+$/.test(text)) {
                            this.handleSuccess(text, 'EAN_13');
                        }
                    }
                }
            );
             
            this.updateStatus('scanning', 'Đang quét...');

        } catch (err) {
            this.updateStatus('error', err.message);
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
            hints.set(ZXing.DecodeHintType.POSSIBLE_FORMATS, [ZXing.BarcodeFormat.EAN_13]);
            hints.set(ZXing.DecodeHintType.TRY_HARDER, true);
            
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
}
