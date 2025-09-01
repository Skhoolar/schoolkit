#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * SchoolKit Single-File Builder
 * 
 * Concatenates all src/ PHP files into schoolkit.php for single-file distribution.
 * Order: Core classes → Module classes → SchoolKit.php
 */

function stripBOM(string $content): string
{
    // Remove UTF-8 BOM if present
    if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
        $content = substr($content, 3);
    }
    return $content;
}

function processPhpFile(string $filePath): string
{
    if (!file_exists($filePath)) {
        throw new RuntimeException("File not found: {$filePath}");
    }

    $content = file_get_contents($filePath);
    if ($content === false) {
        throw new RuntimeException("Failed to read file: {$filePath}");
    }

    // Strip BOM
    $content = stripBOM($content);

    // Remove opening PHP tag and declare statement
    $content = preg_replace('/^<\?php\s*/', '', $content);
    $content = preg_replace('/^declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;\s*\n?/', '', $content);

    // Remove namespace declarations (we'll inline everything)
    $content = preg_replace('/^namespace\s+[^;]+;\s*\n?/m', '', $content);
    
    // Remove use statements for standard PHP classes (handle whitespace variations)
    $content = preg_replace('/^\s*use\s+(InvalidArgumentException|RuntimeException|DateTime|DateTimeZone|DateInterval|Exception|PDO|PDOStatement|PDOException)\s*;\s*\n?/m', '', $content);

    // Update class names to include full namespace
    $content = preg_replace_callback(
        '/^((?:abstract\s+)?(?:final\s+)?class\s+)(\w+)/m',
        function($matches) use ($filePath) {
            $className = $matches[2];
            
            if (strpos($filePath, 'src/Core/') !== false) {
                return $matches[1] . 'Skhoolar_SchoolKit_Core_' . $className;
            } elseif (strpos($filePath, 'src/Modules/') !== false) {
                return $matches[1] . 'Skhoolar_SchoolKit_Modules_' . $className;
            } elseif (basename($filePath) === 'SchoolKit.php') {
                return $matches[1] . 'Skhoolar_SchoolKit_' . $className;
            }
            
            return $matches[0];
        },
        $content
    );

    // Update use statements to use our flattened class names
    $useReplacements = [
        'use Skhoolar\\SchoolKit\\Core\\DB;' => '// use Skhoolar\\SchoolKit\\Core\\DB;',
        'use Skhoolar\\SchoolKit\\Core\\Mail;' => '// use Skhoolar\\SchoolKit\\Core\\Mail;',
        'use Skhoolar\\SchoolKit\\Core\\Events;' => '// use Skhoolar\\SchoolKit\\Core\\Events;',
        'use Skhoolar\\SchoolKit\\Core\\CSRF;' => '// use Skhoolar\\SchoolKit\\Core\\CSRF;',
        'use Skhoolar\\SchoolKit\\Core\\Files;' => '// use Skhoolar\\SchoolKit\\Core\\Files;',
        'use Skhoolar\\SchoolKit\\Core\\Validate;' => '// use Skhoolar\\SchoolKit\\Core\\Validate;',
        'use Skhoolar\\SchoolKit\\Modules\\Directory;' => '// use Skhoolar\\SchoolKit\\Modules\\Directory;',
        'use Skhoolar\\SchoolKit\\Modules\\PTC;' => '// use Skhoolar\\SchoolKit\\Modules\\PTC;',
        'use Skhoolar\\SchoolKit\\Modules\\ASA;' => '// use Skhoolar\\SchoolKit\\Modules\\ASA;',
        'use Skhoolar\\SchoolKit\\Modules\\Messaging;' => '// use Skhoolar\\SchoolKit\\Modules\\Messaging;',
        'use Skhoolar\\SchoolKit\\Modules\\Auth;' => '// use Skhoolar\\SchoolKit\\Modules\\Auth;'
    ];

    $replacementCount = 0;
    foreach ($useReplacements as $old => $new) {
        $beforeLength = strlen($content);
        $content = str_replace($old, $new, $content);
        $afterLength = strlen($content);
        if ($beforeLength !== $afterLength) {
            $replacementCount++;
        }
    }
    // Only warn if this file should have use statements but doesn't
    $shouldHaveUseStatements = (
        strpos($filePath, 'src/Modules/') !== false || 
        basename($filePath) === 'SchoolKit.php'
    );
    if ($replacementCount === 0 && $shouldHaveUseStatements) {
        echo "Warning: Expected use statement replacements in " . basename($filePath) . " but found none\n";
    }

    // Replace class references with flattened names
    $classReplacements = [
        'new DB(' => 'new Skhoolar_SchoolKit_Core_DB(',
        'new Mail(' => 'new Skhoolar_SchoolKit_Core_Mail(',
        'new Events(' => 'new Skhoolar_SchoolKit_Core_Events(',
        'new CSRF(' => 'new Skhoolar_SchoolKit_Core_CSRF(',
        'new Files(' => 'new Skhoolar_SchoolKit_Core_Files(',
        'new Directory(' => 'new Skhoolar_SchoolKit_Modules_Directory(',
        'new PTC(' => 'new Skhoolar_SchoolKit_Modules_PTC(',
        'new ASA(' => 'new Skhoolar_SchoolKit_Modules_ASA(',
        'new Messaging(' => 'new Skhoolar_SchoolKit_Modules_Messaging(',
        'new Auth(' => 'new Skhoolar_SchoolKit_Modules_Auth(',
        'Validate::' => 'Skhoolar_SchoolKit_Core_Validate::',
        ': DB' => ': Skhoolar_SchoolKit_Core_DB',
        ': Mail' => ': Skhoolar_SchoolKit_Core_Mail',
        ': Events' => ': Skhoolar_SchoolKit_Core_Events',
        ': CSRF' => ': Skhoolar_SchoolKit_Core_CSRF',
        ': Files' => ': Skhoolar_SchoolKit_Core_Files',
        ': Directory' => ': Skhoolar_SchoolKit_Modules_Directory',
        ': PTC' => ': Skhoolar_SchoolKit_Modules_PTC',
        ': ASA' => ': Skhoolar_SchoolKit_Modules_ASA',
        ': Messaging' => ': Skhoolar_SchoolKit_Modules_Messaging',
        ': Auth' => ': Skhoolar_SchoolKit_Modules_Auth',
        '?Directory' => '?Skhoolar_SchoolKit_Modules_Directory',
        '?PTC' => '?Skhoolar_SchoolKit_Modules_PTC',
        '?ASA' => '?Skhoolar_SchoolKit_Modules_ASA',
        '?Messaging' => '?Skhoolar_SchoolKit_Modules_Messaging',
        '?Auth' => '?Skhoolar_SchoolKit_Modules_Auth'
    ];

    $classReplacementCount = 0;
    foreach ($classReplacements as $old => $new) {
        $beforeLength = strlen($content);
        $content = str_replace($old, $new, $content);
        $afterLength = strlen($content);
        if ($beforeLength !== $afterLength) {
            $classReplacementCount++;
        }
    }
    // Only warn if this file should have class references but doesn't
    $shouldHaveClassReferences = (
        strpos($filePath, 'src/Modules/') !== false || 
        basename($filePath) === 'SchoolKit.php'
    );
    if ($classReplacementCount === 0 && $shouldHaveClassReferences) {
        echo "Warning: Expected class reference replacements in " . basename($filePath) . " but found none\n";
    }

    return $content;
}

function extractClassName(string $filePath): ?string
{
    $content = file_get_contents($filePath);
    if ($content === false) {
        return null;
    }
    
    // Extract class name from file
    if (preg_match('/^(?:abstract\s+|final\s+)?class\s+(\w+)/m', $content, $matches)) {
        return $matches[1];
    }
    
    return null;
}

function generateFlattenedClassName(string $filePath, string $className): string
{
    if (strpos($filePath, 'src/Core/') !== false) {
        return 'Skhoolar_SchoolKit_Core_' . $className;
    } elseif (strpos($filePath, 'src/Modules/') !== false) {
        return 'Skhoolar_SchoolKit_Modules_' . $className;
    } elseif (basename($filePath) === 'SchoolKit.php') {
        return 'Skhoolar_SchoolKit_' . $className;
    }
    
    return $className;
}

function generateNamespacedClassName(string $filePath, string $className): string
{
    if (strpos($filePath, 'src/Core/') !== false) {
        return 'Skhoolar\\\\SchoolKit\\\\Core\\\\' . $className;
    } elseif (strpos($filePath, 'src/Modules/') !== false) {
        return 'Skhoolar\\\\SchoolKit\\\\Modules\\\\' . $className;
    } elseif (basename($filePath) === 'SchoolKit.php') {
        return 'Skhoolar\\\\SchoolKit\\\\' . $className;
    }
    
    return $className;
}

function buildSingleFile(): void
{
    echo "Building SchoolKit single-file distribution...\n";

    $buildContent = "<?php\n\ndeclare(strict_types=1);\n\n";
    
    // Add header comment
    $buildContent .= "/**\n";
    $buildContent .= " * SchoolKit by Skhoolar - Single File Distribution (MySQL only)\n";
    $buildContent .= " * Generated: " . date('Y-m-d H:i:s') . "\n";
    $buildContent .= " * \n";
    $buildContent .= " * SchoolKit is a simple, modular micro-framework for building school applications.\n";
    $buildContent .= " * Requires: PHP 8.2+, ext-pdo, MySQL/MariaDB\n";
    $buildContent .= " */\n\n";

    // Add simple PSR-4 autoloader for external dependencies
    $buildContent .= "// Simple PSR-4 Autoloader for SchoolKit\n";
    $buildContent .= "if (!class_exists('Skhoolar_SchoolKit_SchoolKit')) {\n";
    $buildContent .= "    spl_autoload_register(function (\$class) {\n";
    $buildContent .= "        // Only handle our flattened class names\n";
    $buildContent .= "        if (strpos(\$class, 'Skhoolar_SchoolKit_') !== 0) {\n";
    $buildContent .= "            return;\n";
    $buildContent .= "        }\n";
    $buildContent .= "        // Classes are already loaded in this file\n";
    $buildContent .= "    });\n";
    $buildContent .= "}\n\n";

    // Define file processing order
    $coreFiles = [
        'src/Core/Validate.php',
        'src/Core/Events.php', 
        'src/Core/DB.php',
        'src/Core/Mail.php',
        'src/Core/CSRF.php',
        'src/Core/Files.php'
    ];

    $moduleFiles = [
        'src/Modules/Directory.php',
        'src/Modules/PTC.php',
        'src/Modules/ASA.php',
        'src/Modules/Messaging.php',
        'src/Modules/Auth.php'
    ];

    $mainFiles = [
        'src/SchoolKit.php'
    ];

    $allFiles = array_merge($coreFiles, $moduleFiles, $mainFiles);

    echo "Processing files:\n";
    
    foreach ($allFiles as $file) {
        echo "  - {$file}\n";
        
        if (!file_exists($file)) {
            throw new RuntimeException("Required file not found: {$file}");
        }

        $content = processPhpFile($file);
        $buildContent .= "// === {$file} ===\n\n";
        $buildContent .= $content;
        $buildContent .= "\n\n";
    }

    // Generate class aliases dynamically for backward compatibility
    $buildContent .= "// Class aliases for backward compatibility\n";
    
    // Generate aliases for all processed files
    foreach ($allFiles as $file) {
        $className = extractClassName($file);
        if ($className) {
            $flattenedName = generateFlattenedClassName($file, $className);
            $namespacedName = generateNamespacedClassName($file, $className);
            
            $buildContent .= "if (!class_exists('{$namespacedName}')) {\n";
            $buildContent .= "    class_alias('{$flattenedName}', '{$namespacedName}');\n";
            $buildContent .= "}\n";
        }
    }
    
    // Convenience alias for main SchoolKit class
    $buildContent .= "if (!class_exists('SchoolKit')) {\n";
    $buildContent .= "    class_alias('Skhoolar_SchoolKit_SchoolKit', 'SchoolKit');\n";
    $buildContent .= "}\n";

    // Write the built file
    $outputFile = 'schoolkit.php';
    
    if (file_put_contents($outputFile, $buildContent) === false) {
        throw new RuntimeException("Failed to write output file: {$outputFile}");
    }

    echo "Built: {$outputFile} (" . number_format(strlen($buildContent)) . " bytes)\n";

    // Syntax check
    echo "Running syntax check...\n";
    exec("php -l {$outputFile}", $output, $returnCode);
    
    foreach ($output as $line) {
        echo "  {$line}\n";
    }

    if ($returnCode !== 0) {
        throw new RuntimeException("Syntax check failed!");
    }

    echo "✓ Syntax check passed\n";
    echo "✓ Build completed successfully\n";
}

try {
    buildSingleFile();
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}