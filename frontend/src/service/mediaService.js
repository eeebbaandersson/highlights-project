import { api } from './api'

const ALLOWED_TYPES = [
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/gif',
    'video/mp4',
    'video/quicktime',
    'video/webm',
]

const MAX_FILE_SIZE_BYTES = 50 * 1024 * 1024 // 50 MB
const VIDEO_EXTENSIONS = ['.mp4', '.webm', '.mov', '.m4v', '.ogg']

export const mediaService = {
    validateFile(file) {
        if (!file) return null;
        if (!ALLOWED_TYPES.includes(file.type)) {
            throw new Error('Unsupported file type. Use JPG, PNG, WebP, GIF, MP4, WebM, or MOV.')
        }
        if (file.size > MAX_FILE_SIZE_BYTES) {
            throw new Error('File is too large (max 50 MB).')
        }
    },

    isVideoHighlight(highlight) {
        if (!highlight?.mediaUrl) return false

        const key = (highlight.mediaKey || '').toLowerCase()
        if (key.includes('/video/') || key.startsWith('video/')) {
            return true
        }

        const cleanUrl = highlight.mediaUrl.split('?')[0].toLowerCase()
        return VIDEO_EXTENSIONS.some((ext) => cleanUrl.endsWith(ext))
    },

    async upload(file) {
        this.validateFile(file)

        const { uploadUrl, objectKey } = await api.post('/media/presign', {
            mimeType: file.type,
        })

        const uploadResponse = await fetch(uploadUrl, {
            method: 'PUT',
            headers: {
                'Content-Type': file.type,
            },
            body: file,
        })

        if (!uploadResponse.ok) {
            throw new Error(`Media upload failed (${uploadResponse.status})`)
        }

        return objectKey
    },

}
