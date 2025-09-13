<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Aws\S3\S3Client;

class SetupMinIOBucket extends Command
{
    protected $signature = 'minio:setup {bucket=clonefest2}';
    protected $description = 'Create and configure MinIO bucket for public access';

    public function handle()
    {
        $bucketName = $this->argument('bucket');

        try {
            $s3Client = new S3Client([
                'version' => 'latest',
                'region' => config('filesystems.disks.s3.region'),
                'endpoint' => config('filesystems.disks.s3.endpoint'),
                'use_path_style_endpoint' => config('filesystems.disks.s3.use_path_style_endpoint'),
                'credentials' => [
                    'key' => config('filesystems.disks.s3.key'),
                    'secret' => config('filesystems.disks.s3.secret'),
                ],
            ]);

            // Create bucket if it doesn't exist
            if (!$s3Client->doesBucketExist($bucketName)) {
                $s3Client->createBucket(['Bucket' => $bucketName]);
                $this->info("Created bucket: {$bucketName}");
            } else {
                $this->info("Bucket already exists: {$bucketName}");
            }

            // Set public read policy
            $policy = [
                'Version' => '2012-10-17',
                'Statement' => [
                    [
                        'Effect' => 'Allow',
                        'Principal' => ['AWS' => ['*']],
                        'Action' => ['s3:GetObject'],
                        'Resource' => ["arn:aws:s3:::{$bucketName}/*"]
                    ]
                ]
            ];

            $s3Client->putBucketPolicy([
                'Bucket' => $bucketName,
                'Policy' => json_encode($policy)
            ]);

            $this->info("Set public read policy for bucket: {$bucketName}");
            $this->info("Bucket is now publicly accessible for reading!");

        } catch (\Exception $e) {
            $this->error("Failed to setup bucket: " . $e->getMessage());
            return 1;
        }

        return 0;
    }
}
