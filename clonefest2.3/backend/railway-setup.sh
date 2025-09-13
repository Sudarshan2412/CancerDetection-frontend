#!/bin/bash

# Laravel Railway Deployment Setup

echo "🚀 Starting Laravel deployment..."

# Install Composer dependencies
echo "📦 Installing dependencies..."
composer install --no-dev --optimize-autoloader --no-interaction

# Generate application key if needed
if [ -z "$APP_KEY" ]; then
    echo "🔑 Generating application key..."
    php artisan key:generate --force
fi

# Clear and cache configuration
echo "⚡ Optimizing Laravel..."
php artisan config:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Create storage symlink
echo "🔗 Creating storage symlink..."
php artisan storage:link --force

# Run database migrations
echo "🗄️  Running migrations..."
php artisan migrate --force

echo "✅ Laravel setup complete!"