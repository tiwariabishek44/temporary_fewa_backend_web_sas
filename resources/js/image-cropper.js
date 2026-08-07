import Cropper from 'cropperjs';

/**
 * Alpine.js data component for image cropping with Cropper.js.
 *
 * Usage in Blade:
 *   x-data="imageCropper({ property: 'photo', aspectRatio: 1, maxWidth: 2048, maxHeight: 2048 })"
 */
export function imageCropper({
    property = '',
    aspectRatio = null,
    maxWidth = 2048,
    maxHeight = 2048,
} = {}) {
    return {
        open: false,
        cropper: null,
        uploading: false,
        imageUrl: null,
        localPreviewUrl: null,
        originalFileName: 'cropped.png',

        pickFile() {
            this.$refs.fileInput.click();
        },

        onFileSelected(event) {
            const file = event.target.files?.[0];
            if (!file) return;

            this.originalFileName = file.name;

            const reader = new FileReader();
            reader.onload = (e) => {
                this.imageUrl = e.target.result;
                this.open = true;

                this.$nextTick(() => {
                    this.initCropper();
                });
            };
            reader.readAsDataURL(file);

            // Reset so re-selecting the same file triggers change
            event.target.value = '';
        },

        initCropper() {
            if (this.cropper) {
                this.cropper.destroy();
                this.cropper = null;
            }

            const image = this.$refs.cropperImage;
            if (!image) return;

            const options = {
                viewMode: 1,
                dragMode: 'move',
                autoCropArea: 1,
                restore: false,
                guides: true,
                center: true,
                highlight: false,
                cropBoxMovable: true,
                cropBoxResizable: !aspectRatio,
                toggleDragModeOnDblclick: false,
                responsive: true,
            };

            if (aspectRatio) {
                options.aspectRatio = aspectRatio;
            }

            this.cropper = new Cropper(image, options);
        },

        zoomIn() {
            this.cropper?.zoom(0.1);
        },

        zoomOut() {
            this.cropper?.zoom(-0.1);
        },

        rotateLeft() {
            this.cropper?.rotate(-90);
        },

        rotateRight() {
            this.cropper?.rotate(90);
        },

        reset() {
            this.cropper?.reset();
        },

        confirm() {
            if (!this.cropper || this.uploading) return;

            this.uploading = true;

            // Transparent canvas — areas outside the source image stay alpha=0
            // instead of being flattened to black (the JPEG default).
            const canvas = this.cropper.getCroppedCanvas({
                maxWidth,
                maxHeight,
                fillColor: 'transparent',
                imageSmoothingEnabled: true,
                imageSmoothingQuality: 'high',
            });

            canvas.toBlob(
                (blob) => {
                    if (!blob) {
                        this.uploading = false;
                        return;
                    }

                    const safeName = this.originalFileName.replace(/\.[^.]+$/, '') + '.png';
                    const file = new File([blob], safeName, { type: 'image/png' });

                    // Immediate local preview so the user sees the cropped result
                    // before the Livewire round-trip completes.
                    if (this.localPreviewUrl) {
                        URL.revokeObjectURL(this.localPreviewUrl);
                    }
                    this.localPreviewUrl = URL.createObjectURL(blob);

                    const component = window.Livewire?.find(
                        this.$root.closest('[wire\\:id]')?.getAttribute('wire:id')
                    );

                    if (component) {
                        component.upload(
                            property,
                            file,
                            () => {
                                this.uploading = false;
                                this.closeModal();
                            },
                            () => {
                                this.uploading = false;
                            },
                        );
                    } else {
                        this.uploading = false;
                    }
                },
                'image/png',
            );
        },

        cancel() {
            this.closeModal();
        },

        closeModal() {
            if (this.cropper) {
                this.cropper.destroy();
                this.cropper = null;
            }
            this.imageUrl = null;
            this.open = false;
        },
    };
}
