#!/usr/bin/env node

/**
 * Node.js script to generate dotted maps server-side
 * This script uses the dotted-map-next library to generate SVG maps
 */

const fs = require('fs');
const path = require('path');

// Check if dotted-map-next is available
let DottedMap;
try {
    const lib = require('@setkernel/dotted-map-next');
    // The library is an ES module compiled to CommonJS: the class is the default export
    DottedMap = lib.default || lib;
} catch (error) {
    console.error('Error: @setkernel/dotted-map-next is not installed. Run: npm install @setkernel/dotted-map-next');
    process.exit(1);
}

// Get input file from command line arguments
const inputFile = process.argv[2];

if (!inputFile) {
    console.error('Usage: node generate-map.js <input-file>');
    process.exit(1);
}

// Check if input file exists
if (!fs.existsSync(inputFile)) {
    console.error('Error: Input file does not exist');
    process.exit(1);
}

try {
    // Read and parse input data
    const inputData = fs.readFileSync(inputFile, 'utf8');
    const data = JSON.parse(inputData);
    
    const { config, pins } = data;
    
    // Validate required configuration
    if (!config || !config.width || !config.height) {
        console.error('Error: Missing required configuration (width, height)');
        process.exit(1);
    }
    
    // Create map settings
    const mapSettings = {
        width: parseInt(config.width),
        height: parseInt(config.height),
        grid: config.grid || 'vertical'
    };
    
    // The library rejects null for these, so only pass them when set
    if (Array.isArray(config.countries) && config.countries.length > 0) {
        mapSettings.countries = config.countries;
    }
    if (config.region) {
        mapSettings.region = config.region;
    }
    
    // Validate map settings
    if (mapSettings.width < 100 || mapSettings.width > 2000) {
        console.error('Error: Width must be between 100 and 2000');
        process.exit(1);
    }
    
    if (mapSettings.height < 100 || mapSettings.height > 2000) {
        console.error('Error: Height must be between 100 and 2000');
        process.exit(1);
    }
    
    if (!['vertical', 'diagonal'].includes(mapSettings.grid)) {
        console.error('Error: Grid must be either "vertical" or "diagonal"');
        process.exit(1);
    }
    
    // Create dotted map instance
    const map = new DottedMap(mapSettings);
    
    // Add pins if provided
    if (pins && Array.isArray(pins)) {
        pins.forEach(pin => {
            try {
                if (pin.lat && pin.lng) {
                    map.addPin({
                        lat: parseFloat(pin.lat),
                        lng: parseFloat(pin.lng),
                        data: pin.data || {},
                        svgOptions: pin.svgOptions || {}
                    });
                }
            } catch (error) {
                console.error('Warning: Invalid pin data:', pin, error.message);
            }
        });
    }
    
    // Generate SVG settings
    const svgSettings = {
        shape: config.shape || 'circle',
        color: config.color || '#333333',
        backgroundColor: config.backgroundColor || '#ffffff',
        radius: parseFloat(config.radius) || 2
    };
    
    // Validate SVG settings
    if (!['circle', 'hexagon'].includes(svgSettings.shape)) {
        console.error('Error: Shape must be either "circle" or "hexagon"');
        process.exit(1);
    }
    
    if (!/^#[0-9A-Fa-f]{6}$/.test(svgSettings.color)) {
        console.error('Error: Color must be a valid hex color code');
        process.exit(1);
    }
    
    if (!/^#[0-9A-Fa-f]{6}$/.test(svgSettings.backgroundColor)) {
        console.error('Error: Background color must be a valid hex color code');
        process.exit(1);
    }
    
    if (svgSettings.radius < 0.1 || svgSettings.radius > 10) {
        console.error('Error: Radius must be between 0.1 and 10');
        process.exit(1);
    }
    
    // Generate SVG
    const svg = map.getSVG(svgSettings);
    
    // Output SVG
    console.log(svg);
    
} catch (error) {
    console.error('Error generating map:', error.message);
    process.exit(1);
}