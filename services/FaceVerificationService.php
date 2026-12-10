<?php
declare(strict_types=1);

// services/FaceVerificationService.php — Azure Face API identity verification helper.
// Reads credentials from AZURE_FACE_ENDPOINT / AZURE_FACE_KEY env vars or config/azure_face.php.
class FaceVerificationService
{
    private string $endpoint = '';
    private string $apiKey   = '';

    public function __construct()
    {
        $endpoint = (string) (getenv('AZURE_FACE_ENDPOINT') ?: '');
        $key      = (string) (getenv('AZURE_FACE_KEY') ?: '');

        $localFile = __DIR__ . '/../config/azure_face.php';
        if (($endpoint === '' || $key === '') && is_file($localFile)) {
            $cfg = require $localFile;
            if (is_array($cfg)) {
                $endpoint = $endpoint ?: (string) ($cfg['endpoint'] ?? '');
                $key      = $key ?: (string) ($cfg['key'] ?? '');
            }
        }

        $this->endpoint = rtrim($endpoint, '/');
        $this->apiKey   = trim($key);
    }

    public function isConfigured(): bool
    {
        return $this->endpoint !== '' && $this->apiKey !== '';
    }

    public function verifyMechanic(string $licenseImage, string $profileImage, string $selfieImage): array
    {
        if (!$this->isConfigured()) {
            return [
                'success'       => false,
                'approved'      => false,
                'score'         => 0,
                'profile_score' => 0,
                'selfie_score'  => 0,
                'message'       => 'Face verification service is not configured.',
            ];
        }

        try {
            $licenseFaceId = $this->detectFace($licenseImage);
            $profileFaceId = $this->detectFace($profileImage);
            $selfieFaceId  = $this->detectFace($selfieImage);

            if (!$licenseFaceId || !$profileFaceId || !$selfieFaceId) {
                return [
                    'success'       => false,
                    'approved'      => false,
                    'score'         => 0,
                    'profile_score' => 0,
                    'selfie_score'  => 0,
                    'message'       => 'Face detection failed on one or more images.',
                ];
            }

            $profileRes   = $this->verifyFaces($licenseFaceId, $profileFaceId);
            $selfieRes    = $this->verifyFaces($licenseFaceId, $selfieFaceId);
            $profileScore = round((float) ($profileRes['confidence'] ?? 0) * 100, 2);
            $selfieScore  = round((float) ($selfieRes['confidence'] ?? 0) * 100, 2);
            $finalScore   = round(($profileScore + $selfieScore) / 2, 2);
            $approved     = ($finalScore >= 75.0);

            return [
                'success'       => true,
                'approved'      => $approved,
                'score'         => $finalScore,
                'profile_score' => $profileScore,
                'selfie_score'  => $selfieScore,
                'message'       => $approved ? 'Identity verified.' : 'Manual review required.',
            ];
        } catch (Throwable $e) {
            return [
                'success'       => false,
                'approved'      => false,
                'score'         => 0,
                'profile_score' => 0,
                'selfie_score'  => 0,
                'message'       => 'Verification request failed.',
            ];
        }
    }

    private function detectFace(string $imagePath): ?string
    {
        if (!is_file($imagePath)) {
            return null;
        }
        $bytes = file_get_contents($imagePath);
        if ($bytes === false) {
            return null;
        }

        $ch = curl_init($this->endpoint . '/face/v1.0/detect?returnFaceId=true&recognitionModel=recognition_04');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $bytes,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/octet-stream',
                'Ocp-Apim-Subscription-Key: ' . $this->apiKey,
            ],
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);
        if (!$resp) {
            return null;
        }
        $data = json_decode((string) $resp, true);
        return $data[0]['faceId'] ?? null;
    }

    private function verifyFaces(string $faceId1, string $faceId2): array
    {
        $ch = curl_init($this->endpoint . '/face/v1.0/verify');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode(['faceId1' => $faceId1, 'faceId2' => $faceId2]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Ocp-Apim-Subscription-Key: ' . $this->apiKey,
            ],
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);
        return $resp ? (json_decode((string) $resp, true) ?: []) : [];
    }
}
