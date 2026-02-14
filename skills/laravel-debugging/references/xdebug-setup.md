# Xdebug Setup and Configuration

## Installation

### Linux (Ubuntu/Debian)

```bash
# Install via PECL
sudo pecl install xdebug

# Find xdebug.so location
php-config --extension-dir

# Enable extension
sudo phpenmod xdebug

# Restart PHP-FPM
sudo systemctl restart php-fpm
```

### macOS

```bash
# Install via Homebrew
brew install php@8.2

# Xdebug is included with Homebrew PHP
# Verify installation
php -v | grep Xdebug
```

### Windows

1. Download Xdebug DLL from https://xdebug.org/download.php
2. Place DLL in `php/ext/` directory
3. Add to `php.ini`:
```ini
zend_extension=php_xdebug.dll
```

## Configuration

### php.ini Settings

```ini
[xdebug]
zend_extension=xdebug.so

# Enable debugging and development features
xdebug.mode=debug,develop

# Start debugging automatically
xdebug.start_with_request=yes

# Connection settings
xdebug.client_host=127.0.0.1
xdebug.client_port=9003

# IDE key for VS Code
xdebug.idekey=VSCODE

# Logging (for troubleshooting)
xdebug.log=/tmp/xdebug.log
xdebug.log_level=7

# Variable limits
xdebug.var_display_max_children=256
xdebug.var_display_max_data=1024
xdebug.var_display_max_depth=5
```

### Verify Configuration

```bash
# Check if Xdebug is loaded
php -m | grep xdebug

# Show Xdebug configuration
php -i | grep xdebug

# Test Xdebug
php -r "xdebug_break();"
```

## Xdebug Modes

Xdebug has multiple modes (comma-separated):
- `debug` - Step debugging
- `develop` - Development aids (stack traces, errors)
- `coverage` - Code coverage
- `gcstats` - Garbage collection statistics
- `profile` - Profiling
- `trace` - Function tracing

Example:
```ini
xdebug.mode=debug,develop,coverage
```

## Port Configuration

### Xdebug 2.x
Uses port 9000:
```ini
xdebug.remote_port=9000
xdebug.remote_host=127.0.0.1
```

### Xdebug 3.x
Uses port 9003:
```ini
xdebug.client_port=9003
xdebug.client_host=127.0.0.1
```

## Troubleshooting

### Connection Refused

```bash
# Check if Xdebug is listening
netstat -an | grep 9003

# Test connection
telnet 127.0.0.1 9003

# Check firewall
sudo ufw status
```

### Xdebug Not Loaded

```bash
# Check php.ini path
php --ini

# Verify extension file exists
ls -la $(php-config --extension-dir)/xdebug.so

# Check for errors
php -v
```

### Performance Issues

```ini
# Disable for production
xdebug.mode=off

# Or only enable when needed
xdebug.start_with_request=no
```

## IDE Configuration

### VS Code
Install "PHP Debug" extension by Xdebug

### PhpStorm
Settings → PHP → Debug → Xdebug
Port: 9003
Accept external connections

## Browser Extensions

Install Xdebug helper for one-click debugging:
- Chrome: Xdebug Helper
- Firefox: Xdebug Helper
- Safari: Xdebug Toggler

## Docker Setup

### docker-compose.yml

```yaml
version: '3.8'
services:
  app:
    build: .
    ports:
      - "9003:9003"
    environment:
      XDEBUG_MODE: debug,develop
      XDEBUG_CONFIG: client_host=host.docker.internal client_port=9003
    volumes:
      - ./src:/app
```

### Dockerfile

```dockerfile
RUN pecl install xdebug && \
    docker-php-ext-enable xdebug

# Configure Xdebug
RUN echo "xdebug.mode=debug,develop" > /usr/local/etc/php/conf.d/xdebug.ini && \
    echo "xdebug.start_with_request=yes" >> /usr/local/etc/php/conf.d/xdebug.ini && \
    echo "xdebug.client_host=host.docker.internal" >> /usr/local/etc/php/conf.d/xdebug.ini && \
    echo "xdebug.client_port=9003" >> /usr/local/etc/php/conf.d/xdebug.ini
```

## Verification Test

Create test file `test-xdebug.php`:
```php
<?php
xdebug_break();
echo "Xdebug is working!";
```

Run with debugger connected to verify breakpoints work.
