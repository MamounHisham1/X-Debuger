#!/bin/bash

# Xdebug Installation Script
# Supports: Linux (Ubuntu/Debian), macOS

set -e

echo "================================"
echo "Xdebug Installation Script"
echo "================================"
echo ""

# Detect OS
OS="$(uname -s)"
case "${OS}" in
    Linux*)     MACHINE=Linux;;
    Darwin*)    MACHINE=Mac;;
    *)          MACHINE="UNKNOWN:${OS}"
esac

echo "Detected OS: ${MACHINE}"
echo ""

# Function to install Xdebug on Linux
install_xdebug_linux() {
    echo "Installing Xdebug on Linux (Ubuntu/Debian)..."

    # Check if PECL is available
    if ! command -v pecl &> /dev/null; then
        echo "PECL not found. Installing PEAR..."
        sudo apt-get update
        sudo apt-get install -y php-pear php-dev
    fi

    # Install Xdebug via PECL
    echo "Installing Xdebug via PECL..."
    sudo pecl install xdebug

    # Find PHP configuration directory
    PHP_INI_DIR=$(php --ini | grep "Scan for additional .ini files" | sed -e "s|.*: *||")
    echo "PHP configuration directory: ${PHP_INI_DIR}"

    # Create Xdebug INI file
    XDEBUG_INI="${PHP_INI_DIR}/xdebug.ini"

    echo "Creating ${XDEBUG_INI}..."
    sudo tee "${XDEBUG_INI}" > /dev/null <<EOF
[xdebug]
zend_extension=xdebug.so
xdebug.mode=debug,develop
xdebug.start_with_request=yes
xdebug.client_host=127.0.0.1
xdebug.client_port=9003
xdebug.idekey=VSCODE
xdebug.log=/tmp/xdebug.log
xdebug.log_level=0
EOF

    echo "Xdebug configuration written to ${XDEBUG_INI}"
}

# Function to install Xdebug on macOS
install_xdebug_mac() {
    echo "Installing Xdebug on macOS..."

    # Check if Homebrew is installed
    if ! command -v brew &> /dev/null; then
        echo "Homebrew not found. Please install Homebrew first:"
        echo "  /bin/bash -c \"\$(curl -fsSL https://raw.githubusercontent.com/Homebrew/install/HEAD/install.sh)\""
        exit 1
    fi

    # Check if PHP is installed via Homebrew
    if ! brew list php@8.2 &> /dev/null && ! brew list php@8.3 &> /dev/null; then
        echo "PHP not found via Homebrew. Installing PHP 8.2..."
        brew install php@8.2
    fi

    # Xdebug is included with Homebrew PHP
    echo "Xdebug is included with Homebrew PHP installation."

    # Find PHP configuration directory
    PHP_INI_DIR=$(php --ini | grep "Scan for additional .ini files" | sed -e "s|.*: *||")
    echo "PHP configuration directory: ${PHP_INI_DIR}"

    # Check if Xdebug INI already exists
    XDEBUG_INI="${PHP_INI_DIR}/xdebug.ini"

    if [ -f "${XDEBUG_INI}" ]; then
        echo "Xdebug INI already exists at ${XDEBUG_INI}"
        echo "Backing up to ${XDEBUG_INI}.bak"
        sudo cp "${XDEBUG_INI}" "${XDEBUG_INI}.bak"
    fi

    # Create Xdebug INI file
    echo "Creating ${XDEBUG_INI}..."
    sudo tee "${XDEBUG_INI}" > /dev/null <<EOF
[xdebug]
zend_extension=xdebug.so
xdebug.mode=debug,develop
xdebug.start_with_request=yes
xdebug.client_host=127.0.0.1
xdebug.client_port=9003
xdebug.idekey=VSCODE
xdebug.log=/tmp/xdebug.log
xdebug.log_level=0
EOF

    echo "Xdebug configuration written to ${XDEBUG_INI}"
}

# Function to verify Xdebug installation
verify_xdebug() {
    echo ""
    echo "================================"
    echo "Verifying Xdebug installation..."
    echo "================================"

    # Check if Xdebug is loaded
    if php -v | grep -q "Xdebug"; then
        echo "✓ Xdebug is loaded"
        php -v | grep Xdebug
    else
        echo "✗ Xdebug is not loaded"
        echo ""
        echo "PHP version info:"
        php -v
        echo ""
        echo "Loaded modules:"
        php -m
        exit 1
    fi

    # Show Xdebug configuration
    echo ""
    echo "Xdebug configuration:"
    php -i | grep "xdebug" | head -n 20

    # Check if port 9003 is available
    echo ""
    echo "Checking port 9003..."
    if netstat -an 2>/dev/null | grep -q "9003"; then
        echo "✓ Port 9003 is available"
    elif command -v lsof &> /dev/null && lsof -i :9003 &> /dev/null; then
        echo "✓ Port 9003 is in use (may have listener)"
    else
        echo "⚠ Port 9003 status unknown"
    fi

    echo ""
    echo "================================"
    echo "Xdebug installation complete!"
    echo "================================"
    echo ""
    echo "Next steps:"
    echo "1. Restart PHP-FPM: sudo systemctl restart php-fpm (Linux)"
    echo "2. Restart your web server if needed"
    echo "3. Test connection: bash scripts/test-connection.sh"
    echo "4. Set up VS Code: bash scripts/setup-vscode.sh"
    echo ""
}

# Main installation logic
case "${MACHINE}" in
    Linux)
        install_xdebug_linux
        verify_xdebug
        ;;
    Mac)
        install_xdebug_mac
        verify_xdebug
        ;;
    *)
        echo "Unsupported OS: ${MACHINE}"
        echo "Please install Xdebug manually:"
        echo "  https://xdebug.org/docs/install"
        exit 1
        ;;
esac
